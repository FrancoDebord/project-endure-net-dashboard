<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Import ponctuel, sur le serveur en ligne, des tirages Cohorte B exportés en local (cb:selection-export).
 *
 * Garde-fous :
 *  - refuse si l'une des tables cible contient déjà des lignes (rien n'est jamais écrasé ni supprimé) ;
 *  - vérifie la somme de contrôle du fichier et la présence des colonnes (migrations à jour) ;
 *  - conserve les identifiants (les tirages et remplacements se référencent entre eux) ;
 *  - recode les auteurs (created_by, released_by…) par e-mail vers les comptes en ligne ;
 *  - --dry-run : affiche ce qui serait fait sans rien écrire.
 */
class CbSelectionImport extends Command
{
    protected $signature = 'cb:selection-import {file : Fichier JSON produit par cb:selection-export} {--dry-run : Vérifier sans rien écrire}';

    protected $description = 'Importe les tirages Cohorte B exportés en local (tables vides uniquement)';

    public function handle(): int
    {
        $path = $this->argument('file');
        $path = is_file($path) ? $path : base_path($path);
        if (!is_file($path)) {
            $this->error("Fichier introuvable : {$path}");
            return self::FAILURE;
        }
        $data = json_decode(file_get_contents($path), true);
        if (!is_array($data) || !isset($data['tables'], $data['checksum'])) {
            $this->error('Fichier invalide (pas un export cb:selection-export).');
            return self::FAILURE;
        }
        if (hash('sha256', json_encode($data['tables'])) !== $data['checksum']) {
            $this->error('Somme de contrôle incorrecte : le fichier a été modifié ou tronqué.');
            return self::FAILURE;
        }
        $this->line("Export du {$data['exported_at']} ({$data['source']})");

        // 1. Tables présentes, colonnes à jour, tables vides
        foreach (CbSelectionExport::TABLES as $t) {
            if (!Schema::hasTable($t)) {
                $this->error("Table {$t} absente : lancez d'abord les migrations (php artisan migrate --force).");
                return self::FAILURE;
            }
            $missing = array_diff(array_keys($data['tables'][$t][0] ?? []), Schema::getColumnListing($t));
            if ($missing) {
                $this->error("Colonnes absentes dans {$t} : " . implode(', ', $missing) . ' — migrations pas à jour.');
                return self::FAILURE;
            }
            if (($n = DB::table($t)->count()) > 0) {
                $this->error("La table {$t} contient déjà {$n} ligne(s) : import refusé pour ne rien écraser. Comparez les données avant toute action.");
                return self::FAILURE;
            }
        }

        // 2. Recodage des auteurs par e-mail
        $map = [];
        foreach ($data['users'] as $localId => $u) {
            $onlineId = DB::table('users')->where('email', $u['email'])->value('id');
            $map[$localId] = $onlineId;
            $this->line(sprintf('  utilisateur local #%s %s → %s', $localId, $u['email'], $onlineId ? "en ligne #{$onlineId}" : 'ABSENT en ligne (auteur laissé vide)'));
        }
        $remap = function (array $row) use ($map) {
            foreach (CbSelectionExport::USER_COLUMNS as $c) {
                if (array_key_exists($c, $row) && $row[$c] !== null) $row[$c] = $map[$row[$c]] ?? null;
            }
            return $row;
        };

        foreach (CbSelectionExport::TABLES as $t) {
            $this->line(sprintf('  %-26s %d ligne(s) à insérer', $t, count($data['tables'][$t])));
        }
        if ($this->option('dry-run')) {
            $this->info('Vérification terminée (--dry-run) : aucune donnée écrite.');
            return self::SUCCESS;
        }

        // 3. Insertion (ordre : plans → tirages → ménages), identifiants conservés
        DB::transaction(function () use ($data, $remap) {
            foreach (CbSelectionExport::TABLES as $t) {
                foreach (array_chunk(array_map($remap, $data['tables'][$t]), 200) as $chunk) {
                    DB::table($t)->insert($chunk);
                }
            }
        });

        // 4. Contrôle
        $ok = true;
        foreach (CbSelectionExport::TABLES as $t) {
            $n = DB::table($t)->count();
            $expected = count($data['tables'][$t]);
            $this->line(sprintf('  %-26s %d / %d %s', $t, $n, $expected, $n === $expected ? 'OK' : 'ÉCART'));
            $ok = $ok && $n === $expected;
        }
        $ok ? $this->info('Import terminé.') : $this->error('Écart de comptage : vérifiez les tables.');
        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
