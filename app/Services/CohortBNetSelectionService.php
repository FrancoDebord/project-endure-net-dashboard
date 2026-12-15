<?php

namespace App\Services;

use App\Models\CbSelectedHousehold;
use App\Models\CbSelectionDraw;
use App\Models\CbSelectionPlan;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Sélection aléatoire des ménages Cohorte B pour le prélèvement des moustiquaires.
 *
 * Pour chaque suivi et chaque bras, on tire au hasard des ménages jusqu'à couvrir la cible
 * de moustiquaires (30 par défaut). Ensuite, au fil des Form 10 saisis dans REDCap :
 *  - « Compléter » : si les moustiquaires prélevées + celles attendues des ménages non encore
 *    visités n'atteignent pas la cible, on tire d'autres ménages pour combler le déficit ;
 *  - « Libérer » : si la cible est atteinte, les ménages non visités sont désélectionnés et
 *    redeviennent disponibles pour les autres suivis.
 *
 * Un ménage est éligible s'il est du bon bras, a encore au moins une moustiquaire de l'étude non
 * prélevée, n'a pas de Form 10 à ce suivi et n'est pas sélectionné (non libéré) à un autre suivi.
 */
class CohortBNetSelectionService
{
    public const ARMS           = ['1' => 'PERMANET DUAL', '2' => 'INTERCEPTOR G2'];
    public const ARM_COLORS     = ['1' => '#5B21B6', '2' => '#0369A1'];
    public const DEFAULT_TARGET = 30;

    private ?array $context = null;

    public function __construct(private CohortBFollowUpService $followUp) {}

    private static function norm(?string $code): string
    {
        return strtoupper(preg_replace('/\s+/', '', (string) $code));
    }

    /**
     * Ménages Cohorte B enrichis des moustiquaires encore disponibles (non prélevées à un suivi).
     * @return array{households: Collection, timepoints: array}
     */
    public function context(): array
    {
        if ($this->context !== null) return $this->context;

        $data = $this->followUp->loadAll();

        // Moustiquaires de l'étude réellement retirées (Form 10 : fub_bednet_withdrawn = Oui), tous suivis confondus.
        // Un Form 10 saisi ne signifie pas que la moustiquaire a été retirée (non vue, refus, …).
        $withdrawnCodes = [];   // hh => [code => true]
        $withdrawnCount = [];   // hh => nb de moustiquaires retirées
        foreach ($data['timepoints'] as $tp) {
            foreach ($tp['netRows'] as $r) {
                if (empty($r['withdrawn'])) continue;
                $withdrawnCount[$r['hh']] = ($withdrawnCount[$r['hh']] ?? 0) + 1;
                if ($r['code'] !== '') $withdrawnCodes[$r['hh']][$r['code']] = true;
            }
        }

        $households = $data['households']->map(function ($h, $id) use ($withdrawnCodes, $withdrawnCount) {
            $availableCodes = collect($h['netCodes'])
                ->filter(fn($c) => self::norm($c) === '' || !isset($withdrawnCodes[$id][self::norm($c)]))
                ->all();
            return $h + [
                'availableCount' => max(0, count($h['netCodes']) - ($withdrawnCount[$id] ?? 0)),
                'availableCodes' => $availableCodes,
            ];
        });

        return $this->context = ['households' => $households, 'timepoints' => $data['timepoints']];
    }

    /**
     * Statut du ménage au suivi donné (non_visite / non_realise [Form 10a : suivi non fait] / en_cours / realise)
     * et nb de moustiquaires réellement retirées.
     */
    private function tpStatus(string $tp, string $id): array
    {
        $s = $this->context()['timepoints'][$tp]['statusById'][$id] ?? null;
        return [
            'status'    => $s['status'] ?? 'non_visite',
            'withdrawn' => (int) ($s['netsWithdrawn'] ?? 0),
            'notDone'   => $s['notDoneReason'] ?? '',
            'assessed'  => (int) ($s['netsAssessed'] ?? 0),
            'date'      => $s['date'] ?? '',
            'agent'     => $s['agent'] ?? '',
        ];
    }

    /** Ménages tirables pour ce suivi × bras */
    public function eligiblePool(string $tp, string $arm): Collection
    {
        // Indisponibles : déjà sélectionnés à ce suivi, ou en attente de visite à un autre suivi.
        // Un ménage visité à un autre suivi reste tirable s'il lui reste des moustiquaires non prélevées
        // (ex. moustiquaire introuvable lors de la visite).
        $busy = CbSelectedHousehold::whereNull('released_at')->get(['timepoint', 'household_id'])
            ->filter(fn($s) => $s->timepoint === $tp
                || $this->tpStatus($s->timepoint, $s->household_id)['status'] === 'non_visite')
            ->pluck('household_id')->flip();

        return $this->context()['households']
            ->filter(fn($h, $id) => $h['brasKey'] === $arm
                && $h['availableCount'] > 0
                && !$busy->has($id)
                && $this->tpStatus($tp, $id)['status'] === 'non_visite')
            ->values();
    }

    // ── Tirage ─────────────────────────────────────────────────────────────

    public const SEED_MAX = 999999999;

    /** Clé de tri pseudo-aléatoire, déterminée par la graine : SHA-256("graine:valeur") en hexadécimal */
    public static function sortKey(int $seed, string $value): string
    {
        return hash('sha256', $seed . ':' . $value);
    }

    /**
     * Ordre aléatoire reproductible des ménages : tri par SHA-256(graine:household_id).
     * Avec $spread, les grappes sont ordonnées par SHA-256(graine:grappe:<nom>) puis parcourues
     * à tour de rôle (1er ménage de chaque grappe, puis 2e, …) pour répartir les prélèvements.
     * Le résultat ne dépend que de la graine et de l'ensemble des ménages (pas de leur ordre d'entrée).
     *
     * @param array<array{id: string, cluster: string, nets: int}> $pool
     */
    public static function randomOrder(array $pool, int $seed, bool $spread): array
    {
        usort($pool, fn($a, $b) => strcmp(self::sortKey($seed, $a['id']), self::sortKey($seed, $b['id'])));
        if (!$spread) return $pool;

        $groups = [];
        foreach ($pool as $h) $groups[$h['cluster']][] = $h;
        uksort($groups, fn($a, $b) => strcmp(self::sortKey($seed, "grappe:$a"), self::sortKey($seed, "grappe:$b")));

        $out = [];
        for ($i = 0; count($out) < count($pool); $i++) {
            foreach ($groups as $g) {
                if (isset($g[$i])) $out[] = $g[$i];
            }
        }
        return $out;
    }

    /**
     * Algorithme de tirage (pur, rejouable) : parcours de l'ordre aléatoire en cumulant les moustiquaires
     * jusqu'à couvrir $needNets, puis $reserve ménages supplémentaires.
     * @return array<array{id: string, cluster: string, nets: int}>
     */
    public static function pick(array $pool, int $seed, bool $spread, int $needNets, int $reserve): array
    {
        $picked = [];
        $nets   = 0;
        $extra  = 0;
        foreach (self::randomOrder($pool, $seed, $spread) as $h) {
            if ($nets >= $needNets) {
                if ($extra >= $reserve) break;
                $extra++;
            }
            $picked[] = $h;
            $nets    += $h['nets'];
        }
        return $picked;
    }

    public static function newSeed(): int
    {
        return random_int(1, self::SEED_MAX);
    }

    /**
     * Tire des ménages jusqu'à couvrir $needNets moustiquaires, plus $reserve ménages de réserve,
     * et journalise le tirage (graine, paramètres, ménages éligibles, ménages retenus).
     * @return array{households: int, nets: int, poolSize: int, seed: int}
     */
    private function drawInto(CbSelectionPlan $plan, int $needNets, int $reserve, int $batch, ?int $seed): array
    {
        $seed ??= self::newSeed();
        $pool = $this->eligiblePool($plan->timepoint, $plan->arm)
            ->map(fn($h) => ['id' => $h['id'], 'cluster' => $h['cluster'], 'nets' => $h['availableCount']])
            ->sortBy('id')->values()->all();
        $picked = self::pick($pool, $seed, $plan->spread_clusters, $needNets, $reserve);
        $nets   = array_sum(array_column($picked, 'nets'));

        CbSelectionDraw::create([
            'plan_id' => $plan->id, 'timepoint' => $plan->timepoint, 'arm' => $plan->arm, 'batch' => $batch,
            'seed' => $seed, 'need_nets' => $needNets, 'reserve' => $reserve, 'spread_clusters' => $plan->spread_clusters,
            'pool' => $pool, 'picked' => array_column($picked, 'id'), 'created_by' => auth()->id(),
        ]);

        $rank = (int) CbSelectedHousehold::where('plan_id', $plan->id)->max('rank');
        DB::transaction(function () use ($picked, $plan, $batch, &$rank) {
            foreach ($picked as $h) {
                CbSelectedHousehold::updateOrCreate(
                    ['timepoint' => $plan->timepoint, 'household_id' => $h['id']],   // un ménage libéré peut être retiré à nouveau
                    [
                        'plan_id'        => $plan->id,
                        'arm'            => $plan->arm,
                        'rank'           => ++$rank,
                        'batch'          => $batch,
                        'nets_planned'   => min(255, $h['nets']),
                        'released_at'    => null,
                        'release_reason' => null,
                        'released_by'    => null,
                        'created_by'     => auth()->id(),
                    ]
                );
            }
        });

        return ['households' => count($picked), 'nets' => $nets, 'poolSize' => count($pool), 'seed' => $seed];
    }

    /** Refuse toute réinitialisation / libération / remplacement / nouveau tirage sur un tirage verrouillé */
    private static function assertUnlocked(?CbSelectionPlan $plan, string $action): void
    {
        if ($plan && $plan->isLocked()) {
            throw new \RuntimeException("Tirage verrouillé le {$plan->locked_at->format('d/m/Y H:i')} : {$action} impossible.");
        }
    }

    /** Verrouille définitivement le tirage d'un suivi × bras */
    public function lock(string $tp, string $arm): CbSelectionPlan
    {
        $plan = CbSelectionPlan::where(['timepoint' => $tp, 'arm' => $arm])->firstOrFail();
        if (!$plan->households()->whereNull('released_at')->exists()) {
            throw new \RuntimeException('Aucun ménage sélectionné : rien à verrouiller.');
        }
        if (!$plan->isLocked()) {
            $plan->update(['locked_at' => now(), 'locked_by' => auth()->id()]);
        }
        return $plan;
    }

    /** Tirage initial pour un suivi × bras */
    public function draw(string $tp, string $arm, int $target, int $reserve, bool $spread, ?int $seed = null): array
    {
        $plan = CbSelectionPlan::firstOrNew(['timepoint' => $tp, 'arm' => $arm]);
        self::assertUnlocked($plan->exists ? $plan : null, 'nouveau tirage');
        if ($plan->exists && $plan->households()->whereNull('released_at')->exists()) {
            throw new \RuntimeException('Une sélection est déjà active pour ce bras. Utilisez « Compléter » ou réinitialisez-la.');
        }
        $plan->fill(['target_nets' => $target, 'spread_clusters' => $spread, 'created_by' => auth()->id()])->save();

        $batch = (int) $plan->households()->max('batch') + 1;
        return $this->drawInto($plan, $target, $reserve, $batch, $seed);
    }

    /** Complète la sélection lorsque les moustiquaires prélevées + attendues n'atteignent pas la cible */
    public function complete(string $tp, string $arm, int $reserve, ?int $seed = null): array
    {
        $plan = CbSelectionPlan::where(['timepoint' => $tp, 'arm' => $arm])->firstOrFail();
        $deficit = $this->armState($plan)['deficit'];
        if ($deficit <= 0 && $reserve <= 0) {
            throw new \RuntimeException('Aucun déficit : les ménages sélectionnés suffisent à atteindre la cible.');
        }
        $batch = (int) $plan->households()->max('batch') + 1;
        return $this->drawInto($plan, $deficit, $reserve, $batch, $seed) + ['deficit' => $deficit];
    }

    /** Désélectionne les ménages non encore visités (redeviennent disponibles pour les autres suivis) */
    public function releasePending(string $tp, string $arm, string $reason): int
    {
        $plan = CbSelectionPlan::where(['timepoint' => $tp, 'arm' => $arm])->firstOrFail();
        self::assertUnlocked($plan, 'libération des ménages');
        $ids  = collect($this->armState($plan)['rows'])->where('state', 'pending')->pluck('rowId');

        return CbSelectedHousehold::whereIn('id', $ids)->update([
            'released_at' => now(), 'release_reason' => $reason, 'released_by' => auth()->id(),
        ]);
    }

    public function releaseOne(CbSelectedHousehold $row, string $reason): void
    {
        self::assertUnlocked($row->plan, 'libération d\'un ménage');
        if ($this->tpStatus($row->timepoint, $row->household_id)['status'] !== 'non_visite') {
            throw new \RuntimeException("Le ménage {$row->household_id} a déjà un Form 10 à ce suivi : il ne peut pas être libéré.");
        }
        $row->update(['released_at' => now(), 'release_reason' => $reason, 'released_by' => auth()->id()]);
    }

    /**
     * Candidats au remplacement d'un ménage : ménages éligibles du même bras, du même village et de la même
     * grappe, jamais sélectionnés à ce suivi (un ménage déjà libéré à ce suivi l'a été pour une raison).
     * On garde ceux qui ont le même nombre de moustiquaires disponibles ; à défaut, le nombre le plus proche.
     * @return array{pool: array<array{id: string, cluster: string, nets: int}>, nets: int, exact: bool}
     */
    /**
     * Nombre de moustiquaires à faire couvrir par un remplaçant :
     *  - ménage non visité : toutes ses moustiquaires disponibles ;
     *  - ménage visité (Form 10 complets, ou Form 10a « suivi non fait ») : moustiquaires attendues au tirage
     *    non retirées (remplacement sur mesure du reste) ; 0 si tout a été retiré.
     * 'incomplete' : Form 10 pas encore tous saisis → on attend la fin de la saisie.
     * @return array{need: int, partial: bool, incomplete: bool}
     */
    private function replaceNeed(CbSelectedHousehold $row, array $st, ?array $h): array
    {
        if ($st['status'] === 'non_visite') {
            $avail = $h['availableCount'] ?? $row->nets_planned;
            return ['need' => min($row->nets_planned, $avail) ?: $row->nets_planned, 'partial' => false, 'incomplete' => false];
        }
        $need = max(0, $row->nets_planned - $st['withdrawn']);
        return [
            'need'       => $need,
            'partial'    => $st['withdrawn'] > 0 && $need > 0,
            'incomplete' => $st['status'] !== 'non_realise' && $st['assessed'] < $row->nets_planned,
        ];
    }

    public function replacementCandidates(CbSelectedHousehold $row): array
    {
        $h = $this->context()['households']->get($row->household_id);
        if ($h === null) {
            throw new \RuntimeException("Ménage {$row->household_id} introuvable dans REDCap.");
        }
        $nets  = $this->replaceNeed($row, $this->tpStatus($row->timepoint, $row->household_id), $h)['need'];
        $taken = CbSelectedHousehold::where('timepoint', $row->timepoint)->pluck('household_id')->flip();

        $all = $this->eligiblePool($row->timepoint, $row->arm)
            ->filter(fn($c) => $c['village'] === $h['village'] && $c['cluster'] === $h['cluster'] && !$taken->has($c['id']))
            ->map(fn($c) => ['id' => $c['id'], 'cluster' => $c['cluster'], 'nets' => $c['availableCount']]);
        if ($all->isEmpty()) {
            return ['pool' => [], 'nets' => $nets, 'exact' => false];
        }
        $best = $all->min(fn($c) => abs($c['nets'] - $nets));
        return [
            'pool'  => $all->filter(fn($c) => abs($c['nets'] - $nets) === $best)->sortBy('id')->values()->all(),
            'nets'  => $nets,
            'exact' => $best === 0,
        ];
    }

    /**
     * Remplace un ménage indisponible : le libère s'il ne l'est pas encore (s'il n'a pas été visité), puis tire au hasard (graine
     * journalisée, rejouable) un ménage du même village / même grappe / même nombre de moustiquaires.
     * Le remplaçant prend la place du ménage remplacé dans l'ordre de visite.
     * Un ménage visité qui n'a pas donné toutes les moustiquaires attendues (Form 10a « suivi non fait », Form 10
     * sans retrait, ou retrait partiel) peut aussi être remplacé « sur mesure » : le remplaçant est choisi avec le
     * nombre de moustiquaires manquantes. Le ménage visité reste « visité » (fiches REDCap conservées), non libéré.
     * Refusé sur un tirage verrouillé : la liste des ménages est alors définitive.
     * @return array{replacement: string, nets: int, wanted: int, exact: bool, poolSize: int, seed: int, released: bool}
     */
    public function replace(CbSelectedHousehold $row, string $reason, ?int $seed = null): array
    {
        self::assertUnlocked($row->plan, 'remplacement d\'un ménage');
        $st      = $this->tpStatus($row->timepoint, $row->household_id);
        $visited = $st['status'] !== 'non_visite';
        $need    = $this->replaceNeed($row, $st, $this->context()['households']->get($row->household_id));
        if ($visited && $need['incomplete']) {
            throw new \RuntimeException("Ménage {$row->household_id} : {$st['assessed']} Form 10 saisi(s) sur {$row->nets_planned} moustiquaire(s) attendue(s). Attendre la fin de la saisie avant de le remplacer.");
        }
        if ($visited && $need['need'] === 0) {
            throw new \RuntimeException("Le ménage {$row->household_id} a retiré toutes les moustiquaires attendues ({$st['withdrawn']}) : rien à remplacer.");
        }
        if ($done = CbSelectedHousehold::where('replaces_id', $row->id)->first()) {
            throw new \RuntimeException("Le ménage {$row->household_id} a déjà été remplacé par {$done->household_id}.");
        }

        $c = $this->replacementCandidates($row);
        if (!$c['pool']) {
            throw new \RuntimeException("Aucun ménage disponible pour remplacer {$row->household_id} dans le même village et la même grappe"
                . ' (ménages du bras non sélectionnés à ce suivi, sans Form 10, avec des moustiquaires non prélevées). Le ménage n\'a pas été libéré.');
        }

        $seed ??= self::newSeed();
        // need_nets = 1 : le rejeu retient le premier ménage de l'ordre aléatoire (chaque candidat a ≥ 1 moustiquaire)
        $picked = self::pick($c['pool'], $seed, false, 1, 0)[0];

        CbSelectionDraw::create([
            'plan_id' => $row->plan_id, 'timepoint' => $row->timepoint, 'arm' => $row->arm, 'batch' => 0,
            'replaces_household' => $row->household_id, 'seed' => $seed, 'need_nets' => 1, 'reserve' => 0,
            'spread_clusters' => false, 'pool' => $c['pool'], 'picked' => [$picked['id']], 'created_by' => auth()->id(),
        ]);

        // Un ménage visité sans retrait n'est pas libéré : il garde ses fiches à ce suivi
        $wasPending = !$visited && $row->released_at === null;
        if ($wasPending) {
            $row->update(['released_at' => now(), 'release_reason' => mb_substr("Remplacé — $reason", 0, 120), 'released_by' => auth()->id()]);
        }
        CbSelectedHousehold::create([
            'plan_id' => $row->plan_id, 'timepoint' => $row->timepoint, 'arm' => $row->arm, 'household_id' => $picked['id'],
            'rank' => $row->rank, 'batch' => 0, 'replaces_id' => $row->id, 'nets_planned' => min(255, $picked['nets']),
            'created_by' => auth()->id(),
        ]);

        return [
            'replacement' => $picked['id'], 'nets' => $picked['nets'], 'wanted' => $c['nets'], 'exact' => $c['exact'],
            'poolSize' => count($c['pool']), 'seed' => $seed, 'released' => $wasPending, 'visited' => $visited,
            'partial' => $need['partial'], 'withdrawn' => $st['withdrawn'],
        ];
    }

    // ── Tirage ciblé ───────────────────────────────────────────────────────

    /**
     * Ménages tirables pour un tirage ciblé : éligibles (mêmes règles que le tirage) et jamais sélectionnés
     * à ce suivi (un ménage libéré à ce suivi l'a été pour une raison).
     */
    private function targetablePool(string $tp, string $arm): Collection
    {
        $taken = CbSelectedHousehold::where('timepoint', $tp)->pluck('household_id')->flip();
        return $this->eligiblePool($tp, $arm)->reject(fn($h) => $taken->has($h['id']))->values();
    }

    /**
     * Choix proposés pour le tirage ciblé : « village|grappe » => [nb de moustiquaires => nb de ménages tirables].
     * @return array<string, array{village: string, cluster: string, nets: array<int, int>}>
     */
    public function targetedOptions(string $tp, string $arm): array
    {
        return $this->targetablePool($tp, $arm)
            ->groupBy(fn($h) => $h['village'] . '|' . $h['cluster'])
            ->map(fn($g) => [
                'village' => $g->first()['village'],
                'cluster' => $g->first()['cluster'],
                'nets'    => $g->countBy('availableCount')->sortKeys()->all(),
            ])
            ->sortKeys(SORT_NATURAL)->all();
    }

    /**
     * Tirage ciblé : tire au hasard $count ménage(s) d'une grappe précise ayant exactement $nets moustiquaires
     * disponibles. Ajouté à la sélection existante (rien n'est modifié ni libéré), en fin d'ordre de visite,
     * et toujours « à prélever » (jamais en réserve). Journalisé et rejouable comme les autres tirages :
     * tous les candidats ont $nets moustiquaires, donc pick(need = $nets × $count) retient exactement $count ménages.
     * Autorisé même sur un tirage verrouillé (ajout de ménages uniquement).
     * @return array{picked: string[], poolSize: int, seed: int}
     */
    public function drawTargeted(string $tp, string $arm, string $village, string $cluster, int $nets, int $count = 1, ?int $seed = null): array
    {
        $plan = CbSelectionPlan::where(['timepoint' => $tp, 'arm' => $arm])->first();
        if (!$plan) {
            throw new \RuntimeException('Aucun tirage pour ce bras à ce suivi : faire d\'abord le tirage initial.');
        }

        $pool = $this->targetablePool($tp, $arm)
            ->filter(fn($h) => $h['village'] === $village && $h['cluster'] === $cluster && $h['availableCount'] === $nets)
            ->map(fn($h) => ['id' => $h['id'], 'cluster' => $h['cluster'], 'nets' => $h['availableCount']])
            ->sortBy('id')->values()->all();
        if (!$pool) {
            throw new \RuntimeException("Aucun ménage tirable avec {$nets} moustiquaire(s) disponible(s) dans la grappe {$cluster} ({$village}).");
        }
        if ($count > count($pool)) {
            throw new \RuntimeException("Seulement " . count($pool) . " ménage(s) tirable(s) avec {$nets} moustiquaire(s) dans la grappe {$cluster} : impossible d'en tirer {$count}.");
        }

        $seed ??= self::newSeed();
        $picked = self::pick($pool, $seed, false, $nets * $count, 0);

        CbSelectionDraw::create([
            'plan_id' => $plan->id, 'timepoint' => $tp, 'arm' => $arm, 'batch' => 0,
            'criteria' => ['village' => $village, 'cluster' => $cluster, 'nets' => $nets, 'count' => $count],
            'seed' => $seed, 'need_nets' => $nets * $count, 'reserve' => 0, 'spread_clusters' => false,
            'pool' => $pool, 'picked' => array_column($picked, 'id'), 'created_by' => auth()->id(),
        ]);

        $rank = (int) CbSelectedHousehold::where('plan_id', $plan->id)->max('rank');
        foreach ($picked as $h) {
            CbSelectedHousehold::create([
                'plan_id' => $plan->id, 'timepoint' => $tp, 'arm' => $arm, 'household_id' => $h['id'],
                'rank' => ++$rank, 'batch' => 0, 'nets_planned' => min(255, $h['nets']), 'created_by' => auth()->id(),
            ]);
        }

        return ['picked' => array_column($picked, 'id'), 'poolSize' => count($pool), 'seed' => $seed];
    }

    // ── Rattachement hors tirage ───────────────────────────────────────────

    /**
     * Rattache à la sélection un ménage du bras visité à ce suivi (Form 10 avec au moins une moustiquaire retirée)
     * sans avoir été sélectionné : ses moustiquaires retirées comptent alors dans la cible. Ce n'est pas un tirage
     * (rien n'est ajouté au journal des tirages) : la ligne porte le motif, l'auteur et la date. Ajouté en fin
     * d'ordre de visite ; la sélection existante n'est pas modifiée (les ménages à visiter peuvent passer en réserve
     * si la cible est atteinte). Autorisé même sur un tirage verrouillé (ajout uniquement, tracé).
     * @return array{withdrawn: int}
     */
    public function attach(string $tp, string $arm, string $householdId, string $reason): array
    {
        $plan = CbSelectionPlan::where(['timepoint' => $tp, 'arm' => $arm])->first();
        if (!$plan) {
            throw new \RuntimeException('Aucun tirage pour ce bras à ce suivi : rien à quoi rattacher le ménage.');
        }
        $h = $this->context()['households']->get($householdId);
        if ($h === null || $h['brasKey'] !== $arm) {
            throw new \RuntimeException("Le ménage {$householdId} n'appartient pas à ce bras.");
        }
        $st = $this->tpStatus($tp, $householdId);
        if ($st['status'] === 'non_visite') {
            throw new \RuntimeException("Le ménage {$householdId} n'a pas de Form 10 à ce suivi : utiliser le tirage ciblé pour l'ajouter.");
        }
        if ($st['withdrawn'] === 0) {
            throw new \RuntimeException("Le ménage {$householdId} n'a retiré aucune moustiquaire à ce suivi : rien à compter dans la cible.");
        }
        $row = CbSelectedHousehold::where(['timepoint' => $tp, 'household_id' => $householdId])->first();
        if ($row && $row->released_at === null) {
            throw new \RuntimeException("Le ménage {$householdId} est déjà dans la sélection de ce suivi.");
        }

        CbSelectedHousehold::updateOrCreate(
            ['timepoint' => $tp, 'household_id' => $householdId],   // un ménage libéré à ce suivi est réactivé
            [
                'plan_id'        => $plan->id,
                'arm'            => $arm,
                'rank'           => (int) CbSelectedHousehold::where('plan_id', $plan->id)->max('rank') + 1,
                'batch'          => 0,
                'replaces_id'    => null,
                'attach_reason'  => mb_substr($reason, 0, 120),
                // moustiquaires effectivement retirées : rien à remplacer
                'nets_planned'   => min(255, $st['withdrawn']),
                'released_at'    => null,
                'release_reason' => null,
                'released_by'    => null,
                'created_by'     => auth()->id(),
            ]
        );

        return ['withdrawn' => $st['withdrawn']];
    }

    /** Libellé d'un tirage / d'une ligne de sélection : initial, complément, remplacement ou ciblé */
    public static function batchLabel(int $batch, ?string $replaces, bool $targeted, bool $short = false): string
    {
        return match (true) {
            $replaces !== null => ($short ? 'Rempl. ' : 'Remplacement de ') . $replaces,
            $targeted          => $short ? 'Ciblé' : 'Tirage ciblé',
            $batch === 1       => $short ? 'Initial' : 'Tirage initial',
            default            => ($short ? 'Compl. ' : 'Complément ') . ($batch - 1),
        };
    }

    public function reset(string $tp, string $arm): void
    {
        self::assertUnlocked(CbSelectionPlan::where(['timepoint' => $tp, 'arm' => $arm])->first(), 'réinitialisation');
        // Les ménages sélectionnés sont supprimés (ils redeviennent disponibles), mais le plan et le
        // journal des tirages sont conservés : les tirages sont seulement marqués comme annulés.
        CbSelectedHousehold::where(['timepoint' => $tp, 'arm' => $arm])->delete();
        CbSelectionDraw::where(['timepoint' => $tp, 'arm' => $arm])->whereNull('reset_at')
            ->update(['reset_at' => now(), 'reset_by' => auth()->id()]);
    }

    // ── État ───────────────────────────────────────────────────────────────

    /** État d'un plan : ménages (ordre de visite) + bilan moustiquaires */
    public function armState(CbSelectionPlan $plan): array
    {
        $households = $this->context()['households'];
        $target     = $plan->target_nets;

        $rows = [];
        $sels = $plan->households()->orderBy('rank')->orderBy('id')->get();
        $hhByRow    = $sels->pluck('household_id', 'id');
        $replacedBy = $sels->whereNotNull('replaces_id')->pluck('household_id', 'replaces_id');
        foreach ($sels as $sel) {
            $h  = $households->get($sel->household_id, ['id' => $sel->household_id]);
            $st = $this->tpStatus($plan->timepoint, $sel->household_id);
            $rows[] = $h + [
                'rowId'       => $sel->id,
                'rank'        => $sel->rank,
                'batch'       => $sel->batch,
                // moustiquaires encore disponibles dans le ménage (capacité)
                'netsAvailable' => isset($h['availableCount']) ? min($sel->nets_planned, $h['availableCount']) : $sel->nets_planned,
                'state'       => $sel->released_at ? 'released' : ($st['status'] !== 'non_visite' ? 'visited' : 'pending'),
                // visité sans aucune moustiquaire retirée (Form 10a « non fait » ou Form 10 sans retrait)
                'failed'      => !$sel->released_at && $st['status'] !== 'non_visite' && $st['withdrawn'] === 0,
                // visité : moustiquaires attendues non retirées (à remplacer sur mesure) / saisie Form 10 incomplète
                'shortfall'   => ($need = $this->replaceNeed($sel, $st, $households->get($sel->household_id)))['need'],
                'incomplete'  => $need['incomplete'],
                'tp'          => $st,
                'releasedAt'  => $sel->released_at,
                'releaseReason' => $sel->release_reason,
                'replaces'    => $sel->replaces_id ? ($hhByRow[$sel->replaces_id] ?? '?') : null,   // ménage remplacé
                'replacedBy'  => $replacedBy[$sel->id] ?? null,                                     // ménage remplaçant
                'targeted'    => $sel->batch === 0 && !$sel->replaces_id && !$sel->attach_reason,   // tirage ciblé
                'attached'    => $sel->attach_reason,                                               // rattaché hors tirage (motif)
                'createdAt'   => $sel->created_at,
            ];
        }

        // Quantité à prélever : dans l'ordre de visite, chaque ménage retenu donne TOUTES ses moustiquaires
        // disponibles, jusqu'à couvrir la cible (le total peut donc la dépasser légèrement). Les ménages
        // suivants (toTake = 0) sont en réserve et ne servent que si un ménage précédent fournit moins que prévu.
        $withdrawn = collect($rows)->where('state', 'visited')->sum(fn($r) => $r['tp']['withdrawn']);
        $remaining = max(0, $target - $withdrawn);
        foreach ($rows as &$r) {
            $r['toTake']  = 0;
            $r['reserve'] = false;
            if ($r['state'] !== 'pending') continue;
            // Pas de retrait partiel : un ménage retenu donne toutes ses moustiquaires disponibles.
            // Un ménage tiré de façon ciblée est choisi pour ses moustiquaires : jamais en réserve.
            $r['reserve'] = $remaining <= 0 && !$r['targeted'];
            $r['toTake']  = $r['reserve'] ? 0 : $r['netsAvailable'];
            $remaining   -= $r['toTake'];
        }
        unset($r);

        $active   = collect($rows)->where('state', '!=', 'released');
        $pending  = $active->where('state', 'pending');
        $planned  = $pending->sum('toTake');
        $capacity = $pending->sum('netsAvailable');

        // Ménages du bras avec un Form 10 à ce suivi mais hors sélection
        $selectedIds = $active->pluck('id')->flip();
        $offSelection = $households
            ->filter(fn($h, $id) => $h['brasKey'] === $plan->arm && !$selectedIds->has($id)
                && $this->tpStatus($plan->timepoint, $id)['status'] !== 'non_visite')
            ->map(fn($h, $id) => ['id' => $id, 'withdrawn' => $this->tpStatus($plan->timepoint, $id)['withdrawn']])
            ->values()->all();

        return [
            'plan'          => $plan,
            'rows'          => $rows,
            'target'        => $target,
            'withdrawn'     => $withdrawn,
            'plannedNets'   => $planned,
            'projected'     => $withdrawn + $planned,
            'spareNets'     => $capacity - $planned,   // moustiquaires des ménages de réserve
            'deficit'       => max(0, $target - $withdrawn - $capacity),
            'reached'       => $withdrawn >= $target,
            'pendingCount'  => $pending->count(),
            'reserveCount'  => $pending->where('reserve', true)->count(),
            'visitedCount'  => $active->where('state', 'visited')->count(),
            'releasedCount' => collect($rows)->where('state', 'released')->count(),
            'offSelection'  => $offSelection,
            'draws'         => $this->draws($plan),
            'lockedAt'      => $plan->locked_at,
            'lockedBy'      => $plan->locker?->name ?? '—',
        ];
    }

    /**
     * Journal des tirages d'un plan, chacun rejoué à partir de sa graine et de la liste des ménages
     * éligibles enregistrée : 'verified' = le rejeu redonne exactement les mêmes ménages dans le même ordre.
     */
    public function draws(CbSelectionPlan $plan): array
    {
        return CbSelectionDraw::with(['creator', 'resetter'])->where('plan_id', $plan->id)->orderBy('id')->get()
            ->map(fn(CbSelectionDraw $d) => [
                'id'       => $d->id,
                'batch'    => $d->batch,
                'replaces' => $d->replaces_household,
                'criteria' => $d->criteria,
                'label'    => self::batchLabel($d->batch, $d->replaces_household, $d->criteria !== null),
                'date'     => $d->created_at,
                'user'     => $d->creator?->name ?? '—',
                'seed'     => $d->seed,
                'needNets' => $d->need_nets,
                'reserve'  => $d->reserve,
                'spread'   => $d->spread_clusters,
                'poolSize' => count($d->pool),
                'poolNets' => array_sum(array_column($d->pool, 'nets')),
                'picked'   => $d->picked,
                'resetAt'  => $d->reset_at,
                'resetBy'  => $d->resetter?->name ?? '—',
                'verified' => array_column(self::pick($d->pool, $d->seed, $d->spread_clusters, $d->need_nets, $d->reserve), 'id') === $d->picked,
            ])->all();
    }

    /** État des deux bras pour un suivi */
    public function state(string $tp): array
    {
        $plans = CbSelectionPlan::where('timepoint', $tp)->get()->keyBy('arm');
        $out = [];
        foreach (self::ARMS as $arm => $label) {
            $out[$arm] = [
                'label'    => $label,
                'color'    => self::ARM_COLORS[$arm],
                'poolSize' => ($pool = $this->eligiblePool($tp, $arm))->count(),
                'poolNets' => $pool->sum('availableCount'),
                'state'    => $plans->has($arm) ? $this->armState($plans[$arm]) : null,
            ];
        }
        return $out;
    }

    /**
     * Moustiquaires réellement retirées à ce suivi (Form 10 : retrait = Oui), par bras, avec le ménage
     * (village, grappe, chef) et sa place dans la sélection (tiré, remplaçant, ciblé, rattaché ou hors sélection).
     * @return array<string, array{label: string, color: string, rows: array}>
     */
    public function withdrawnNets(string $tp): array
    {
        $ctx  = $this->context();
        $sels = CbSelectedHousehold::where('timepoint', $tp)->whereNull('released_at')->get()->keyBy('household_id');

        $out = [];
        foreach (self::ARMS as $arm => $label) {
            $out[$arm] = ['label' => $label, 'color' => self::ARM_COLORS[$arm], 'rows' => []];
        }
        foreach ($ctx['timepoints'][$tp]['netRows'] ?? [] as $r) {
            if (empty($r['withdrawn']) || !isset($out[$r['brasKey']])) continue;
            $h   = $ctx['households']->get($r['hh'], []);
            $sel = $sels->get($r['hh']);
            $out[$r['brasKey']]['rows'][] = $r + [
                'village'   => $h['village'] ?? '',
                'cluster'   => $h['cluster'] ?? '',
                'dag'       => $h['dagLabel'] ?? '',
                'chef'      => $h['chef'] ?? '',
                'selection' => match (true) {
                    $sel === null              => 'Hors sélection',
                    $sel->attach_reason !== null => 'Rattaché',
                    $sel->replaces_id !== null => 'Remplaçant',
                    $sel->batch === 0          => 'Ciblé',
                    $sel->batch === 1          => 'Tirage initial',
                    default                    => 'Complément ' . ($sel->batch - 1),
                },
            ];
        }
        foreach ($out as &$a) {
            usort($a['rows'], fn($x, $y) => [$x['village'], $x['cluster'], $x['hh'], $x['code']] <=> [$y['village'], $y['cluster'], $y['hh'], $y['code']]);
        }
        unset($a);
        return $out;
    }

    /** Nombre de ménages actifs (non libérés) par suivi — pour les onglets */
    public static function activeCounts(): array
    {
        return CbSelectedHousehold::whereNull('released_at')
            ->selectRaw('timepoint, count(*) as n')->groupBy('timepoint')->pluck('n', 'timepoint')->all();
    }
}
