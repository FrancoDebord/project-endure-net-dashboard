<?php

namespace App\Services;

use App\Support\HouseholdHelpers;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Suivi Cohorte A (6, 12, 24, 36 mois) — agrégation des formulaires
 * Visite Ménage, Questionnaire Base, Membres, Avant Suivi, Form 7, Form 9.
 * Le Form 8 n'est plus rempli : le Form 9 est piloté par Q29/Q30 du Questionnaire Base
 * (moustiquaire = Oui → une instance de Form 9 par moustiquaire déclarée en Q30).
 */
class CohortAFollowUpService
{
    use HouseholdHelpers;

    public function __construct(private RedCapService $redcap) {}

    // ══════════════════════════════════════════════════════════════════════════
    // SUIVI COHORTE A (6, 12, 24, 36 mois)
    // Formulaires : Visite Ménage, Questionnaire Base, Membres du ménage,
    //               Formulaire Avant Suivi, Form 7, Form 9 (selon Q29/Q30)
    // ══════════════════════════════════════════════════════════════════════════

    /** Code de la fenêtre de suivi (fu_number / attrition_followup_evt) */
    public const FU_A_CODES  = ['suivi6' => '1', 'suivi12' => '2', 'suivi24' => '3', 'suivi36' => '4'];
    public const FU_A_LABELS = ['suivi6' => '6 mois', 'suivi12' => '12 mois', 'suivi24' => '24 mois', 'suivi36' => '36 mois'];

    public const STATUS_LABELS = [
        'non_visite'  => 'Non visité',
        'en_cours'    => 'En cours / à compléter',
        'non_realise' => 'Non réalisé',
        'realise'     => 'Suivi réalisé',
    ];

    public const FU_NOTDONE_REASONS = [
        '1' => 'Répondant éligible absent/indisponible', '2' => 'Refus de participer',
        '3' => 'Répondant malade/incapable de répondre', '4' => 'Ménage déménagé et introuvable', '99' => 'Autre',
    ];
    private const NET_ABSENCE_REASONS = [
        '1' => 'Volée', '2' => 'Détruite accidentellement', '3' => 'Vendue',
        '4' => 'Donnée à la famille', '5' => 'Donnée à d\'autres personnes', '6' => 'Jetée',
        '7' => 'Utilisée pour d\'autres usages', '10' => 'Utilisée par la famille ailleurs',
        '99' => 'Autre', '9' => 'Ne sait pas',
    ];
    /** Attrition due à l'usure (PMI « wear and tear ») : détruite, jetée, utilisée à d'autres usages */
    public const ATTRITION_WEAR  = ['2', '6', '7'];
    /** Autres causes d'attrition : volée, vendue, donnée (famille / autres), utilisée par la famille ailleurs */
    public const ATTRITION_OTHER = ['1', '3', '4', '5', '10'];
    private const NET_LOCATIONS = [
        '1' => 'Suspendue au-dessus du couchage', '2' => 'Suspendue, repliée/attachée',
        '3' => 'Non suspendue, non rangée', '4' => 'Rangée sans emballage',
        '5' => 'Rangée dans son emballage', '6' => 'Temporairement indisponible',
    ];
    private const NET_USE_7N = [
        '1' => 'Chaque nuit (7)', '2' => 'La plupart (5-6)', '3' => 'Quelques nuits (1-4)',
        '4' => 'Non utilisée la semaine', '5' => 'Jamais utilisée', '98' => 'Ne sait pas',
    ];
    // ── Form 7 : listes de choix détaillées ──
    private const NET_MATERIAL_USES = [
        '1' => 'Fenêtre / porte / avant-toit', '2' => 'Protection des plantes / cultures', '3' => 'Pêche',
        '4' => 'Séchage du poisson', '5' => 'Literie / rembourrage', '6' => 'Latrines / clôture',
        '7' => 'Réparation d\'autres moustiquaires', '8' => 'Découpée : corde / attache / divers',
        '96' => 'Autre', '98' => 'Ne sait pas',
    ];
    private const NET_NOT_HANGING = [
        '1' => 'Trop difficile à suspendre', '2' => 'Trop courte', '3' => 'Pas d\'espace',
        '4' => 'Personne pour la suspendre', '5' => 'Sera suspendue plus tard', '6' => 'Suspendue uniquement la nuit',
        '7' => 'Gardée jusqu\'à usure des autres', '8' => 'Complètement déchirée', '96' => 'Autre', '98' => 'Ne sait pas',
    ];
    private const NET_SLEEPING_PLACES = [
        '1' => 'Lit avec cadre (complet)', '2' => 'Lit à structure simple', '3' => 'Matelas en mousse',
        '4' => 'Natte en paille', '5' => 'Sur herbe', '6' => 'À même le sol', '7' => 'Jamais utilisée',
        '99' => 'Autre',
    ];
    private const NET_NOT_USED_REASONS = [
        '1' => 'Pas de moustiques', '2' => 'Pas de paludisme', '3' => 'Trop chaud', '4' => 'N\'aime pas l\'odeur',
        '5' => 'Sensation d\'enfermement', '6' => 'Trop vieille / déchirée', '7' => 'Trop sale',
        '8' => 'Non disponible (lavage…)', '9' => 'Utilisateur absent la nuit dernière', '10' => 'Pas nécessaire',
        '96' => 'Autre', '98' => 'Ne sait pas',
    ];
    private const WASH_PRODUCTS = [
        '1' => 'Savon en barre', '2' => 'Détergent (OMO…)', '3' => 'Eau de javel', '4' => 'Mélange de produits', '5' => 'Eau seule',
    ];
    private const WASH_DRY_LOCATIONS = [
        '1' => 'Dehors, sur le sol', '2' => 'Dehors, sur un fil', '3' => 'Dehors, buisson / clôture',
        '4' => 'Intérieur, sur un fil', '5' => 'Intérieur, meuble / sol',
    ];
    private const WASH_DRY_EXPOSURE = ['1' => 'À l\'ombre', '2' => 'Au soleil'];
    private const HOLE_CAUSES = [
        '1' => 'Déchirée par un objet', '2' => 'Tirée et déchirée', '3' => 'Brûlée par une flamme',
        '4' => 'Rats ou souris', '5' => 'Couture ouverte', '6' => 'Autre manière', '7' => 'Ne se souvient pas',
    ];
    private const MODIFICATION_TYPES = [
        '1' => 'Forme modifiée', '2' => 'Ajout pour allonger', '3' => 'Ajout pour renforcer', '4' => 'Autre',
    ];
    /** Réponses ouvertes du Form 7 : champ => question */
    private const F7_OPEN_FIELDS = [
        'net_absence_reason_other'   => 'Q7.1 Sort de la moustiquaire (autre)',
        'net_material_use_other'     => 'Q8.1 Usage du matériau (autre)',
        'net_not_kept_reason'        => 'Q8.2 Pourquoi pas gardée',
        'net_not_hanging_reason_oth' => 'Q10.1 Non suspendue (autre)',
        'no_use_lst_nght_roth'       => 'Q13.1 Non utilisée (autre)',
        'itn_modification_other'     => 'Q30.1 Modification (autre)',
    ];

    private const OTHER_NET_BRANDS = [
        '1' => 'PermaNet 2.0', '2' => 'Dawa Plus', '3' => 'Olyset', '4' => 'Duranet', '5' => 'Interceptor',
        '6' => 'Netprotect', '7' => 'MagNet', '8' => 'Royal Sentry', '9' => 'Yorkool', '10' => 'SafeNet',
        '11' => 'Veeralin', '12' => 'Yahe', '15' => 'PermaNet 3.0', '16' => 'Interceptor G2',
        '17' => 'Olyset Plus', '96' => 'Autre', '97' => 'Fabriquée sur mesure', '98' => 'Sans marque',
    ];
    private const NEW_NET_SOURCES = [
        'oth_net_src_anc' => 'Soins prénatals', 'oth_net_src_vacc' => 'Vaccination enfant',
        'oth_net_src_hf' => 'Autre établissement de santé', 'oth_net_src_school' => 'École',
        'oth_net_src_friend' => 'Proches / amis', 'oth_net_src_pharm' => 'Magasin / pharmacie',
        'oth_net_src_market' => 'Marché / vendeur ambulant', 'oth_net_source' => 'Autre source',
    ];

    /**
     * Charge tous les suivis Cohorte A.
     * @return array{households: Collection, timepoints: array, dags: array}
     */
    public const COMPUTED_CACHE_KEY = 'cohortA.followup.computed.v9';

    public function loadAll(): array
    {
        // Résultat calculé mis en cache (fichier) : évite ~10 s de calcul à chaque affichage.
        // Vidé par RedCapService::clearCache() (bouton « Actualiser »).
        return Cache::store('file')->remember(self::COMPUTED_CACHE_KEY, now()->addMinutes(10), fn() => $this->compute());
    }

    private function compute(): array
    {
        // Ne préchauffer que les données utiles (pas warmAll : l'export des membres
        // dépasse régulièrement le délai REDCap et bloquerait la page)
        $this->redcap->warm(array_merge(
            ['identification', 'study_nets', 'contacts', 'dags'],
            array_map(fn($k) => "fu_a_$k", array_keys(RedCapService::COHORT_A_EVENTS))
        ));

        $households = $this->households(
            $this->redcap->getIdentificationData(),
            $this->redcap->getBaselineContacts(),
            $this->redcap->getStudyNetData(),
            $this->redcap->getDags(),
        );
        $baselineNets = $households->map(fn($h) => count($h['netCodes']));

        $timepoints = [];
        foreach (RedCapService::COHORT_A_EVENTS as $key => $event) {
            $timepoints[$key] = $this->build(
                $this->redcap->getCohortAFollowUpData($event), $households, $baselineNets, $key
            );
        }

        $dags = CohortHouseholds::dags($households);

        return compact('households', 'timepoints', 'dags');
    }

    /** Ménages Cohorte A consentis (baseline), indexés par household_id */
    public function households(array $idRaw, array $contactsRaw = [], array $studyNetRaw = [], array $dagsRaw = []): Collection
    {
        return (new CohortHouseholds)->forCohort('1', $idRaw, $contactsRaw, $studyNetRaw, $dagsRaw);
    }

    /** Indice proportionnel de trous (OMS) : poids 1 / 23 / 196 / 576 */
    private static function phi(array $r): ?int
    {
        // Trous comptés seulement si la moustiquaire a été vue (Q5.1 ; vide = fiche antérieure à la question)
        if (($r['net_present'] ?? '') !== '1' || ($r['net_location'] ?? '') === '6' || ($r['fu_bednet_seen'] ?? '') === '0') return null;
        // Complètement déchirée (999) : pas de comptage possible → classée « déchirée » à part (cf. cohortANetStats)
        if (self::isFullyTorn($r)) return null;
        $holes = $r['itn_has_holes'] ?? '';
        if ($holes === '0') return 0;
        if ($holes !== '1') return null;
        $h = self::holeCounts($r);
        return $h[1] * 1 + $h[2] * 23 + $h[3] * 196 + $h[4] * 576;
    }

    /** Classe d'état physique : bon (≤ 64), acceptable (65–642), déchiré (≥ 643 ou 999) ; null si non évaluable */
    public static function phiCategory(array $r): ?string
    {
        if (($r['net_present'] ?? '') === '1' && ($r['net_location'] ?? '') !== '6'
            && ($r['fu_bednet_seen'] ?? '') !== '0' && self::isFullyTorn($r)) return 'dechire';
        $v = self::phi($r);
        return $v === null ? null : ($v <= 64 ? 'bon' : ($v <= 642 ? 'acceptable' : 'dechire'));
    }

    /** Clé unique d'une fiche Form 7 dans un événement */
    private static function f7Key(array $r): string
    {
        return $r['household_id'] . '#' . ($r['redcap_repeat_instance'] ?? '');
    }

    /** Zones de comptage des trous du Form 7 : toit + 4 côtés */
    public const HOLE_ZONES = ['roof', 'z1', 'z2', 'z3', 'z4'];

    /** Valeur saisie dans le comptage quand la moustiquaire est complètement déchirée (trous non comptables) */
    public const TORN_VALUE = '999';

    /** Champs du comptage des trous (5 zones × 4 tailles) */
    public static function holeFields(): array
    {
        $out = [];
        foreach (self::HOLE_ZONES as $z) foreach ([1, 2, 3, 4] as $k) $out[] = "{$z}_itn_hole_size{$k}";
        return $out;
    }

    /** Nombre de champs du comptage à 999 (0 à 20) */
    public static function tornFieldCount(array $r): int
    {
        return count(array_filter(self::holeFields(), fn($f) => trim((string) ($r[$f] ?? '')) === self::TORN_VALUE));
    }

    /** Moustiquaire complètement déchirée : 999 saisi dans le comptage des trous */
    public static function isFullyTorn(array $r): bool
    {
        return self::tornFieldCount($r) > 0;
    }

    /**
     * Nombre de trous par taille (1 à 4) d'une fiche Form 7.
     * Les trous sont comptés par zone ({zone}_itn_hole_size{k}) ; le total calculé
     * sum_holes_size{k} est utilisé s'il est renseigné, sinon on additionne les zones.
     * @return array<int,int>
     */
    public static function holeCounts(array $r): array
    {
        $out = [];
        $torn = self::isFullyTorn($r);
        foreach ([1, 2, 3, 4] as $k) {
            // 999 = « complètement déchirée », pas un nombre de trous : exclu des sommes
            if ($torn) {
                $out[$k] = array_sum(array_map(fn($z) => ($v = trim((string) ($r["{$z}_itn_hole_size{$k}"] ?? ''))) === self::TORN_VALUE ? 0 : (int) $v, self::HOLE_ZONES));
                continue;
            }
            $sum = trim((string) ($r["sum_holes_size{$k}"] ?? ''));
            $out[$k] = is_numeric($sum)
                ? (int) $sum
                : array_sum(array_map(fn($z) => (int) ($r["{$z}_itn_hole_size{$k}"] ?? 0), self::HOLE_ZONES));
        }
        return $out;
    }

    private static function countBy(Collection $rows, string $field, array $labels): array
    {
        $out = [];
        foreach ($labels as $code => $label) {
            $n = $rows->where($field, (string) $code)->count();
            if ($n > 0) $out[$label] = $n;
        }
        arsort($out);
        return $out;
    }

    /** Répartition d'un champ checkbox (export flat champ___code) : libellé => nombre de fiches */
    private static function countChecked(Collection $rows, string $field, array $labels): array
    {
        $out = [];
        foreach ($labels as $code => $label) {
            $n = $rows->where("{$field}___{$code}", '1')->count();
            if ($n > 0) $out[$label] = $n;
        }
        arsort($out);
        return $out;
    }

    private static function median(Collection $values): ?float
    {
        $s = $values->sort()->values();
        if ($s->isEmpty()) return null;
        $m = intdiv($s->count(), 2);
        return $s->count() % 2 ? (float) $s[$m] : ($s[$m - 1] + $s[$m]) / 2;
    }

    /** Indicateurs moustiquaires de l'étude (Form 7) */
    private function cohortANetStats(Collection $f7): array
    {
        $present = $f7->where('net_present', '1');
        $absent  = $f7->where('net_present', '0');
        $otherUse  = $absent->whereIn('net_absence_reason', ['7', '10']);
        $notHung   = $present->whereIn('net_location', ['3', '4', '5']);
        $notUsed   = $present->where('net_used_last_night', '0');
        $washedRows= $present->where('itn_ever_washed', '1');
        $holeRows  = $present->where('itn_has_holes', '1')->where('net_location', '!=', '6')
            ->filter(fn($r) => ($r['fu_bednet_seen'] ?? '') !== '0'); // Q22 à Q30 : moustiquaires vues seulement
        $washCounts= $washedRows->pluck('itn_wash_count_6m')->filter(fn($v) => is_numeric($v))->map(fn($v) => (int) $v);
        $durations = $present->pluck('net_duration_months')->filter(fn($v) => is_numeric($v) && (int) $v !== 98)->map(fn($v) => (int) $v);
        $sleepers  = $present->where('net_used_last_night', '1')->pluck('fu_num_pers_net')->filter(fn($v) => is_numeric($v) && (int) $v > 0)->map(fn($v) => (int) $v);
        $phis    = $f7->map(fn($r) => self::phi($r))->filter(fn($v) => $v !== null)->values();
        // Complètement déchirées (999) : catégorie « déchirée » sans valeur de pHI (hors médiane)
        $fullyTorn = $present->filter(fn($r) => ($r['net_location'] ?? '') !== '6' && ($r['fu_bednet_seen'] ?? '') !== '0' && self::isFullyTorn($r))->count();
        $sorted  = $phis->sort()->values();
        $median  = $sorted->isEmpty() ? null
            : ($sorted->count() % 2 ? $sorted[intdiv($sorted->count(), 2)]
               : ($sorted[$sorted->count() / 2 - 1] + $sorted[$sorted->count() / 2]) / 2);

        // Attrition (classification PMI des moustiquaires perdues) :
        // usure = détruite, jetée, utilisée à d'autres usages ; autre = volée, vendue, donnée, utilisée ailleurs
        $lostWear  = $absent->whereIn('net_absence_reason', self::ATTRITION_WEAR)->count();
        $lostOther = $absent->whereIn('net_absence_reason', self::ATTRITION_OTHER)->count();

        return [
            'assessed'      => $f7->count(),
            'attrWear'      => $lostWear,
            'attrOther'     => $lostOther,
            'attrUnknown'   => $absent->count() - $lostWear - $lostOther,
            'present'       => $present->count(),
            'absent'        => $f7->where('net_present', '0')->count(),
            'hanging'       => $present->whereIn('net_location', ['1', '2'])->count(),
            'usedLastNight' => $present->where('net_used_last_night', '1')->count(),
            'everyNight'    => $present->where('itn_utilisation_7j', '1')->count(),
            'washed'        => $present->where('itn_ever_washed', '1')->count(),
            'withHoles'     => $present->where('itn_has_holes', '1')->count(),
            'repaired'      => $present->filter(fn($r) => (int) ($r['itn_hole_repaired_full'] ?? 0) + (int) ($r['itn_hole_repaired_partial'] ?? 0) > 0)->count(),
            'phiAssessed'   => $phis->count() + $fullyTorn,
            'phiGood'       => $phis->filter(fn($v) => $v <= 64)->count(),
            'phiAcceptable' => $phis->filter(fn($v) => $v >= 65 && $v <= 642)->count(),
            'phiTorn'       => $phis->filter(fn($v) => $v >= 643)->count() + $fullyTorn,
            'fullyTorn'     => $fullyTorn,
            'phiMedian'     => $median,
            'absenceReasons'=> self::countBy($f7->where('net_present', '0'), 'net_absence_reason', self::NET_ABSENCE_REASONS),
            'locations'     => self::countBy($present, 'net_location', self::NET_LOCATIONS),
            'use7'          => self::countBy($present, 'itn_utilisation_7j', self::NET_USE_7N),
            // ── Détail Form 7 ──
            'otherUse'      => $otherUse->count(),
            'materialUses'  => self::countChecked($otherUse, 'net_material_use', self::NET_MATERIAL_USES),
            'notHung'       => $notHung->count(),
            'notHangingReasons' => self::countBy($notHung, 'net_not_hanging_reason', self::NET_NOT_HANGING),
            'sleepingPlaces'=> self::countBy($present, 'net_sleeping_place_type', self::NET_SLEEPING_PLACES),
            'notUsed'       => $notUsed->count(),
            'notUsedReasons'=> self::countBy($notUsed, 'no_used_last_night_rson', self::NET_NOT_USED_REASONS),
            'sleepersMean'  => $sleepers->isEmpty() ? null : round($sleepers->avg(), 1),
            'durationMedian'=> self::median($durations),
            'washCountMedian' => self::median($washCounts),
            'washCountMean' => $washCounts->isEmpty() ? null : round($washCounts->avg(), 1),
            'washProducts'  => self::countBy($washedRows, 'itn_lastwash_product', self::WASH_PRODUCTS),
            'washDryLocations' => self::countBy($washedRows, 'itn_lastwash_dry_location', self::WASH_DRY_LOCATIONS),
            'washDryExposure'  => self::countBy($washedRows, 'itn_lastwash_dry_exposure', self::WASH_DRY_EXPOSURE),
            'holeAssessed'  => $holeRows->count(),
            'holeCauses'    => self::countChecked($holeRows, 'itn_hole_cause', self::HOLE_CAUSES),
            'modified'      => $holeRows->where('itn_modified', '1')->count(),
            'modificationTypes' => self::countBy($holeRows->where('itn_modified', '1'), 'itn_modification_type', self::MODIFICATION_TYPES),
        ];
    }

    public function build(array $raw, Collection $cohortA, Collection $baselineNets, string $key): array
    {
        $expectedCode = self::FU_A_CODES[$key];
        $rows   = collect($raw)->filter(fn($r) => ($r['household_id'] ?? '') !== '');
        $main   = $rows->filter(fn($r) => ($r['redcap_repeat_instrument'] ?? '') === '')->keyBy('household_id');
        $repeat = fn(string $instr) => $rows->filter(fn($r) =>
            ($r['redcap_repeat_instrument'] ?? '') === $instr && ($r['redcap_repeat_instance'] ?? '') !== '');

        $f7All  = $repeat('form_7_suivi_des_moustiquaires_de_ltude');
        $f9All  = $repeat('form_9_autres_moustiquaires_du_mnage');
        $memAll = $repeat('section_1_membres_du_mnage');
        $f7ByHh = $f7All->groupBy('household_id');
        $f9ByHh = $f9All->groupBy('household_id');
        $memByHh= $memAll->groupBy('household_id');

        // Fiches Form 7 rapprochées des moustiquaires distribuées : clé de fiche => motif
        $f7Class = [];

        $filled = fn(array $r, array $fields) => collect($fields)->contains(fn($f) => ($r[$f] ?? '') !== '');
        $alerts = [];

        // Ménages ayant des données à cet événement mais hors Cohorte A
        $outside = $main->keys()->merge($f7ByHh->keys())->merge($memByHh->keys())->unique()
            ->reject(fn($id) => $cohortA->has($id))
            ->filter(function ($id) use ($main, $f7ByHh, $f9ByHh, $filled) {
                $m = $main->get($id, []);
                return $f7ByHh->has($id) || $f9ByHh->has($id)
                    || $filled($m, ['fu_date', 'fu_done']);
            })->values();
        foreach ($outside as $id) {
            $alerts[] = ['type' => 'warning', 'hh' => $id, 'msg' => 'Formulaires Cohorte A (Avant suivi / Form 7 / Form 9) saisis pour un ménage hors Cohorte A'];
        }

        $hhRows = $cohortA->map(function ($hh, $id) use ($main, $f7ByHh, $f9ByHh, $memByHh, $baselineNets, $filled, $expectedCode, &$alerts, &$f7Class) {
            $m    = $main->get($id, []);
            $f7   = $f7ByHh->get($id, collect());
            $f9   = $f9ByHh->get($id, collect());
            $mem  = $memByHh->get($id, collect());

            $forms = [
                'visite'  => $filled($m, ['a_date_visite_id', 'visit_status', 'a_initiales_id']),
                'qb'      => $filled($m, ['b_date_visit', 'consent_accepted', 'hh_members_n']),
                'membres' => $mem->count() > 0,
                'avant'   => $filled($m, ['fu_date', 'fu_hh_present', 'fu_done']),
                'f7'      => $f7->count() > 0,
                'f9'      => $f9->count() > 0,
            ];
            $hasAny = in_array(true, $forms, true);
            $fuDone = $m['fu_done'] ?? '';
            $status = !$hasAny ? 'non_visite'
                : ($fuDone === '1' ? 'realise' : ($fuDone === '0' ? 'non_realise' : 'en_cours'));

            $netsExpected = (int) $baselineNets->get($id, 0);
            // Une moustiquaire distribuée = une fiche au plus (hors fiches vides, doublons et moustiquaires non distribuées)
            $class = Form7NetReconciler::classify($f7->keyBy(fn($r) => self::f7Key($r)), $hh['netCodes'] ?? [], $status);
            $f7Class += $class;
            $f7Nets = $f7->reject(fn($r) => in_array($class[self::f7Key($r)],
                [Form7NetReconciler::EMPTY_FORM, Form7NetReconciler::DUPLICATE, Form7NetReconciler::NOT_LISTED], true));
            // Form 9 : piloté par Q29 (moustiquaire) et Q30 (nb_moustiquaires) du Questionnaire Base
            $otherNetsYes = ($m['moustiquaire'] ?? '') === '1';
            $otherNetsN   = $otherNetsYes ? (int) ($m['nb_moustiquaires'] ?? 0) : 0;

            // Formulaires manquants (uniquement si le suivi est réalisé)
            $missing = [];
            if ($status === 'realise') {
                if (!$forms['visite'])  $missing[] = 'Visite';
                if (!$forms['qb'])      $missing[] = 'Quest. Base';
                if (!$forms['membres']) $missing[] = 'Membres';
                if ($f7Nets->count() < $netsExpected) $missing[] = 'Form 7 (' . $f7Nets->count() . '/' . $netsExpected . ')';
                if ($otherNetsYes && $f9->count() < $otherNetsN) $missing[] = 'Form 9 (' . $f9->count() . '/' . $otherNetsN . ')';
            }

            // Contrôles de cohérence
            if (($m['fu_number'] ?? '') !== '' && $m['fu_number'] !== $expectedCode) {
                $alerts[] = ['type' => 'critical', 'hh' => $id, 'msg' => "Fenêtre de suivi (fu_number = {$m['fu_number']}) différente de l'événement"];
            }
            $badEvt = $f7->filter(fn($r) => ($r['attrition_followup_evt'] ?? '') !== '' && $r['attrition_followup_evt'] !== $expectedCode)->count();
            if ($badEvt) {
                $alerts[] = ['type' => 'critical', 'hh' => $id, 'msg' => "{$badEvt} Form 7 avec un moment de suivi différent de l'événement"];
            }
            $dupNets = $f7->pluck('fu_num_hh_itn')->filter()->duplicates()->unique()->values();
            if ($dupNets->isNotEmpty()) {
                $alerts[] = ['type' => 'critical', 'hh' => $id, 'msg' => 'Moustiquaire(s) n° ' . $dupNets->implode(', ') . ' saisie(s) plusieurs fois dans le Form 7'];
            }
            $classN = array_count_values($class);
            if ($nEmpty = $classN[Form7NetReconciler::EMPTY_FORM] ?? 0) {
                $alerts[] = ['type' => 'warning', 'hh' => $id, 'msg' => "{$nEmpty} Form 7 sans réponse à Q5 (fiche vide à compléter ou supprimer)"];
            }
            $notListed = $f7->filter(fn($r) => $class[self::f7Key($r)] === Form7NetReconciler::NOT_LISTED)
                ->map(fn($r) => ($r['fu_itn_id_saisie'] ?? '') ?: 'sans code');
            if ($notListed->isNotEmpty()) {
                $alerts[] = ['type' => 'critical', 'hh' => $id, 'msg' => 'Form 7 pour une moustiquaire absente de la distribution baseline : ' . $notListed->implode(', ')];
            }
            if (!$otherNetsYes && $f9->count() > 0) {
                $alerts[] = ['type' => 'warning', 'hh' => $id, 'msg' => 'Form 9 rempli alors que Q29 du Questionnaire Base ≠ Oui'];
            }
            if ($f7->count() > $netsExpected && $netsExpected > 0) {
                $alerts[] = ['type' => 'warning', 'hh' => $id, 'msg' => "Plus de Form 7 ({$f7->count()}) que de moustiquaires distribuées ({$netsExpected})"];
            }

            $date = ($m['fu_date'] ?? '') ?: (($m['a_date_visite_id'] ?? '') ?: (($m['b_date_visit'] ?? '') ?: ($f7->first()['afw_date'] ?? '')));
            $agent = ($m['a_initiales_id'] ?? '') ?: (($m['b_agent_initiales'] ?? '') ?: ($f7->first()['a_fw_initials'] ?? ''));

            return $hh + [
                'status'        => $status,
                'date'          => $date,
                'agent'         => strtoupper($agent),
                'tablet'        => strtoupper(trim($m['a_tablette_id'] ?? '')),
                'forms'         => $forms,
                'missing'       => $missing,
                'hhPresent'     => $m['fu_hh_present'] ?? '',
                'moved'         => ($m['fu_hh_same_location'] ?? '') === '0',
                'notDoneReason' => $m['fu_notdone_reason'] ?? '',
                'newNets'       => ($m['autre_moustiquaire'] ?? '') === '1',
                'newNetsN'      => (int) ($m['nb_total_moustiquaire'] ?? 0),
                'otherNetsYes'  => $otherNetsYes,
                'otherNetsN'    => $otherNetsN,
                'netsExpected'  => $netsExpected,
                'f7Count'       => $f7->count(),
                'f7Nets'        => $f7Nets->count(),
                'netsPresent'   => $f7Nets->where('net_present', '1')->count(),
                'f9Count'       => $f9->count(),
                'memCount'      => $mem->count(),
                '_m'            => $m,
            ];
        })->values();

        // Restreindre les instances répétées aux ménages de la Cohorte A
        $f7A  = $f7All->filter(fn($r) => $cohortA->has($r['household_id']));
        // Indicateurs Form 7 : seulement les moustiquaires distribuées, une fois chacune, des ménages au suivi réalisé
        // (même population que le dénominateur « distribuées »)
        $f7Kept = $f7A->filter(fn($r) => ($f7Class[self::f7Key($r)] ?? '') === Form7NetReconciler::OK);
        $f9A  = $f9All->filter(fn($r) => $cohortA->has($r['household_id']));
        $memA = $memAll->filter(fn($r) => $cohortA->has($r['household_id']));

        $summarize = function (Collection $hhs, Collection $f7Forms, Collection $f7, Collection $f9, Collection $mem) use ($f7Class) {
            $mains   = $hhs->pluck('_m');
            $done    = $hhs->where('status', 'realise');
            $notDone = $mains->where('fu_done', '0');
            return [
                'hhExpected'    => $hhs->count(),
                'hhVisited'     => $hhs->where('status', '!=', 'non_visite')->count(),
                'hhDone'        => $done->count(),
                'hhNotDone'     => $hhs->where('status', 'non_realise')->count(),
                'hhInProgress'  => $hhs->where('status', 'en_cours')->count(),
                'hhAbsent'      => $mains->where('fu_hh_present', '0')->count(),
                'hhMoved'       => $hhs->where('moved', true)->count(),
                'hhIncomplete'  => $done->filter(fn($h) => !empty($h['missing']))->count(),
                'notDoneReasons'=> self::countBy($notDone, 'fu_notdone_reason', self::FU_NOTDONE_REASONS),
                'netsExpected'  => $hhs->sum('netsExpected'),
                'netsExpectedDone' => $done->sum('netsExpected'),
                'nets'          => $this->cohortANetStats($f7),
                // Passage du nombre de fiches Form 7 au nombre de moustiquaires évaluées
                'f7Forms'       => $f7Forms->count(),
                'f7ByReason'    => $f7Forms->countBy(fn($r) => $f7Class[self::f7Key($r)] ?? '')->all(),
                'hhNewNets'     => $hhs->where('newNets', true)->count(),
                'newNetsTotal'  => $hhs->sum('newNetsN'),
                'newNetSources' => collect(self::NEW_NET_SOURCES)
                    ->map(fn($lbl, $f) => $mains->where($f, '1')->count())
                    ->filter()->sortDesc()->mapWithKeys(fn($n, $f) => [self::NEW_NET_SOURCES[$f] => $n])->all(),
                'hhOtherNets'   => $hhs->where('otherNetsYes', true)->count(),
                'otherNetsDeclared' => $hhs->sum('otherNetsN'),
                'f9Count'       => $f9->count(),
                'otherNetsUsed' => $f9->where('other_net_used_last_night', '1')->count(),
                'otherNetBrands'=> self::countBy($f9, 'fw_other_net_brand', self::OTHER_NET_BRANDS),
                'members'       => $mem->count(),
                'memberHh'      => $mem->pluck('household_id')->unique()->count(),
                'memberLiveHere'=> $mem->where('c_live_here', '1')->count(),
                'memberSlept'   => $mem->where('c_spent_last_night', '1')->count(),
                'memberUnder5'  => $mem->filter(fn($r) => ($r['c_age_years'] ?? '') !== '' && (int) $r['c_age_years'] < 5)->count(),
                'memberFemale'  => $mem->where('c_sex', '2')->count(),
            ];
        };

        $all  = $summarize($hhRows, $f7A, $f7Kept, $f9A, $memA);
        $byArm = [];
        foreach (self::BRAS_LABELS as $bk => $bl) {
            $ids = $hhRows->where('brasKey', $bk)->pluck('id')->flip();
            $byArm[$bk] = ['label' => $bl] + $summarize(
                $hhRows->where('brasKey', $bk),
                $f7A->filter(fn($r) => $ids->has($r['household_id'])),
                $f7Kept->filter(fn($r) => $ids->has($r['household_id'])),
                $f9A->filter(fn($r) => $ids->has($r['household_id'])),
                $memA->filter(fn($r) => $ids->has($r['household_id']))
            );
        }

        // Détail par moustiquaire (Form 7)
        $netRows = $f7A->map(function ($r) use ($cohortA, $f7Class) {
            $hh = $cohortA->get($r['household_id'], []);
            return [
                'hh'       => $r['household_id'],
                'bras'     => $hh['bras'] ?? '—',
                'brasKey'  => $hh['brasKey'] ?? '',
                'village'  => $hh['village'] ?? '—',
                'instance' => $r['redcap_repeat_instance'] ?? '',
                'reason'   => $f7Class[self::f7Key($r)] ?? '',
                'num'      => $r['fu_num_hh_itn'] ?? '',
                'code'     => $r['fu_itn_id_saisie'] ?? '',
                'date'     => $r['afw_date'] ?? '',
                'present'  => $r['net_present'] ?? '',
                'absence'  => self::NET_ABSENCE_REASONS[$r['net_absence_reason'] ?? ''] ?? '',
                'absenceCode' => (string) ($r['net_absence_reason'] ?? ''),
                'location' => self::NET_LOCATIONS[$r['net_location'] ?? ''] ?? '',
                'used'     => $r['net_used_last_night'] ?? '',
                'use7'     => self::NET_USE_7N[$r['itn_utilisation_7j'] ?? ''] ?? '',
                'washed'   => $r['itn_ever_washed'] ?? '',
                'phi'      => self::phi($r),
                'fullyTorn'=> ($r['net_present'] ?? '') === '1' && self::isFullyTorn($r),
            ];
        })->sortBy(fn($r) => [$r['hh'], (int) $r['num']])->values()->all();

        // Répartition de chaque question du Form 7 (graphiques)
        $questions = QuestionBreakdown::build(
            Form7Questions::definitions(),
            $f7Kept,
            $hhRows->pluck('brasKey', 'id')->all(),
            array_map('strval', array_keys(self::BRAS_LABELS)),
            ['phi' => fn($r) => self::phiCategory($r)]
        );

        // Réponses ouvertes du Form 7
        $openAnswers = [];
        foreach ($f7A as $r) {
            foreach (self::F7_OPEN_FIELDS as $field => $question) {
                $txt = trim((string) ($r[$field] ?? ''));
                if ($txt === '') continue;
                $hh = $cohortA->get($r['household_id'], []);
                $openAnswers[] = [
                    'question' => $question,
                    'text'     => $txt,
                    'hh'       => $r['household_id'],
                    'bras'     => $hh['bras'] ?? '—',
                    'code'     => ($r['fu_itn_id_saisie'] ?? '') ?: ('n° ' . ($r['fu_num_hh_itn'] ?? '?')),
                    'date'     => $r['afw_date'] ?? '',
                    'agent'    => strtoupper($r['a_fw_initials'] ?? ''),
                ];
            }
        }
        $order7 = array_flip(array_values(self::F7_OPEN_FIELDS));
        usort($openAnswers, fn($a, $b) => [$order7[$a['question']], $a['hh']] <=> [$order7[$b['question']], $b['hh']]);

        // Statut compact de chaque ménage (page de suivi individuel)
        $statusById = $hhRows->mapWithKeys(fn($h) => [$h['id'] => [
            'status'        => $h['status'],
            'date'          => $h['date'],
            'agent'         => $h['agent'],
            'missing'       => $h['missing'],
            'notDoneReason' => self::FU_NOTDONE_REASONS[$h['notDoneReason']] ?? '',
            'moved'         => $h['moved'],
            'netsAssessed'  => $h['f7Nets'],
            'netsPresent'   => $h['netsPresent'],
            'netsExpected'  => $h['netsExpected'],
        ]])->all();

        // Tableau : uniquement les ménages visités (1 600+ ménages attendus par suivi)
        $order = ['non_realise' => 0, 'en_cours' => 1, 'realise' => 2];
        $households = $hhRows->where('status', '!=', 'non_visite')
            ->map(fn($h) => collect($h)->except(['_m', 'netCodes', 'address'])->all())
            ->sortBy(fn($h) => [$order[$h['status']], $h['village'], $h['id']])->values()->all();

        // Avancement par village / grappe
        $byCluster = $hhRows->groupBy(fn($h) => $h['village'] . '|' . $h['cluster'])
            ->map(function ($g) {
                $first = $g->first();
                return [
                    'village'  => $first['village'],
                    'cluster'  => $first['cluster'],
                    'bras'     => $first['bras'],
                    'brasKey'  => $first['brasKey'],
                    'expected' => $g->count(),
                    'visited'  => $g->where('status', '!=', 'non_visite')->count(),
                    'done'     => $g->where('status', 'realise')->count(),
                    'notDone'  => $g->where('status', 'non_realise')->count(),
                ];
            })->sortBy(fn($c) => [$c['village'], $c['cluster']])->values()->all();

        return [
            'key'        => $key,
            'label'      => self::FU_A_LABELS[$key],
            'summary'    => $all,
            'byArm'      => $byArm,
            'households' => $households,
            'byCluster'  => $byCluster,
            'statusById' => $statusById,
            'netRows'    => $netRows,
            'openAnswers'=> $openAnswers,
            'questions'  => $questions,
            'alerts'     => $alerts,
            'outside'    => $outside->all(),
            'tabletDaily'=> self::tabletDaily($main),
        ];
    }

    /**
     * Visites (Form 1a Visite Ménage) par tablette et par jour à cet événement :
     * a_tablette_id × a_date_visite_id (tous les ménages visités).
     */
    private static function tabletDaily(Collection $main): array
    {
        $visits = $main->filter(fn($r) => ($r['a_date_visite_id'] ?? '') !== '')
            ->map(fn($r) => [
                'tablet' => strtolower(trim($r['a_tablette_id'] ?? '')) ?: '(non renseignée)',
                'date'   => substr($r['a_date_visite_id'], 0, 10),
            ]);
        $dates = $visits->pluck('date')->unique()->sort()->values();

        $rows = $visits->groupBy('tablet')->map(function ($g, $tablet) use ($dates) {
            $byDate = $g->countBy('date');
            return [
                'tablet' => $tablet,
                'counts' => $dates->mapWithKeys(fn($d) => [$d => $byDate->get($d, 0)])->all(),
                'total'  => $g->count(),
                'days'   => $byDate->count(),
            ];
        })->sortBy('tablet', SORT_NATURAL)->values();

        return [
            'dates'     => $dates->all(),
            'rows'      => $rows->all(),
            'dayTotals' => $dates->mapWithKeys(fn($d) => [$d => $visits->where('date', $d)->count()])->all(),
            'total'     => $visits->count(),
            'max'       => (int) $rows->flatMap(fn($r) => array_values($r['counts']))->max(),
        ];
    }

}
