<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Export des tirages Cohorte B (plans, tirages, ménages sélectionnés) vers un fichier JSON,
 * pour les recopier tels quels sur le serveur en ligne (commande cb:selection-import).
 * Lecture seule : rien n'est modifié dans la base locale.
 */
class CbSelectionExport extends Command
{
    protected $signature = 'cb:selection-export {file=storage/app/cb-selection-export.json : Fichier JSON à créer}';

    protected $description = 'Exporte les tirages Cohorte B (cb_selection_plans, cb_selection_draws, cb_selected_households) en JSON';

    /** Ordre d'insertion (clés étrangères : plans → tirages → ménages) */
    public const TABLES = ['cb_selection_plans', 'cb_selection_draws', 'cb_selected_households'];

    /** Colonnes qui référencent users.id (recodées par e-mail à l'import) */
    public const USER_COLUMNS = ['created_by', 'released_by', 'locked_by', 'reset_by'];

    public function handle(): int
    {
        $data = ['exported_at' => now()->toIso8601String(), 'source' => config('app.url'), 'tables' => [], 'users' => []];
        $userIds = [];

        foreach (self::TABLES as $t) {
            $rows = DB::table($t)->orderBy('id')->get()->map(fn($r) => (array) $r)->all();
            $data['tables'][$t] = $rows;
            foreach ($rows as $r) {
                foreach (self::USER_COLUMNS as $c) {
                    if (!empty($r[$c])) $userIds[$r[$c]] = true;
                }
            }
            $this->line(sprintf('  %-26s %d ligne(s)', $t, count($rows)));
        }

        // Auteurs des tirages : l'id local peut différer de l'id en ligne → on transporte l'e-mail
        $data['users'] = DB::table('users')->whereIn('id', array_keys($userIds))->get(['id', 'email'])
            ->mapWithKeys(fn($u) => [$u->id => ['email' => $u->email]])->all();
        $data['checksum'] = hash('sha256', json_encode($data['tables']));

        $path = base_path($this->argument('file'));
        @mkdir(dirname($path), 0775, true);
        file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $this->info("Export écrit : {$path}");
        $this->line('Utilisateurs référencés : ' . collect($data['users'])->map(fn($u, $id) => "#{$id} {$u['email']}")->implode(', '));
        return self::SUCCESS;
    }
}
