<?php

namespace App\Http\Controllers\Concerns;

use App\Services\RedCapService;
use Illuminate\Support\Collection;

/**
 * Queries des suivis de cohorte (utilisé par QueriesController, qui fournit q() et visitOf()).
 *
 *  - Cohorte A (6, 12, 24, 36 mois) : Visite Ménage, Questionnaire Base, Membres du ménage,
 *    Formulaire Avant Suivi, Form 7 (une instance par moustiquaire), Form 9.
 *    Le Form 8 n'est plus rempli : le Form 9 dépend de Q29 (moustiquaire) et Q30
 *    (nb_moustiquaires) du Questionnaire Base — une instance par moustiquaire déclarée.
 *    Au suivi 24 mois, le Form 6 (User Acceptability) est aussi rattaché à l'événement.
 *  - Cohorte B (6, 12, 18, 24, 36 mois) : Form 10a (Avant retrait : suivi possible ?) puis
 *    Form 10, une instance par moustiquaire de l'étude : vue ? → sort si non vue ;
 *    si vue : vérification, utilisation, lavage, retrait → code de remplacement.
 *
 *  Les contrôles suivent la logique de branchement REDCap : une question masquée n'est jamais
 *  exigée ; une réponse restée sur une question masquée est signalée comme incohérence.
 *  Certaines questions ont été ajoutées en cours de collecte (Form 7 Q5.1, Form 10 Q00 / retrait,
 *  Form 10a) : leur absence sur les fiches antérieures est signalée en « info ».
 */
trait FollowUpQueryChecks
{
    /** Catalogue des codes (affiché dans la documentation) : code => [sévérité, titre] */
    public const FU_QUERY_CODES = [
        // ── Cohorte A — Avant Suivi / complétude ──
        'Q-FUA-01' => ['warning',  'Formulaires Cohorte A saisis pour un ménage hors Cohorte A'],
        'Q-FUA-02' => ['warning',  'Formulaire Avant Suivi non renseigné (suivi en cours)'],
        'Q-FUA-03' => ['critical', 'Fenêtre de suivi (fu_number) différente de l\'événement'],
        'Q-FUA-04' => ['critical', 'Date de suivi invalide (manquante, future ou antérieure à la baseline)'],
        'Q-FUA-05' => ['critical', 'Suivi non réalisé sans raison'],
        'Q-FUA-06' => ['warning',  'Suivi réalisé mais raison de non-réalisation renseignée'],
        'Q-FUA-07' => ['warning',  'Ménage absent mais suivi déclaré réalisé'],
        'Q-FUA-08' => ['warning',  'Suivi non réalisé mais moustiquaire décrite comme présente / observée'],
        'Q-FUA-09' => ['warning',  'Ménage déménagé sans nouvelles coordonnées GPS'],
        'Q-FUA-10' => ['warning',  'Nouvelles moustiquaires déclarées sans nombre ou sans source'],
        'Q-FUA-11' => ['warning',  'Visite Ménage manquante (suivi réalisé)'],
        'Q-FUA-12' => ['warning',  'Questionnaire Base manquant (suivi réalisé)'],
        'Q-FUA-13' => ['warning',  'Liste des membres du ménage non saisie au suivi'],
        'Q-FUA-14' => ['critical', 'Form 7 incomplet : moins de fiches que de moustiquaires distribuées'],
        'Q-FUA-15' => ['critical', 'Q29 du Questionnaire Base non renseignée (suivi réalisé)'],
        'Q-FUA-16' => ['warning',  'Form 9 incomplet : moins de fiches que de moustiquaires déclarées (Q30)'],
        'Q-FUA-17' => ['warning',  'Form 9 saisi alors que Q29 ≠ Oui'],
        'Q-FUA-18' => ['warning',  'Q29 = Oui sans nombre de moustiquaires (Q30)'],
        'Q-FUA-19' => ['warning',  'Raison de non-réalisation « Autre » sans précision (Q6.1)'],
        'Q-FUA-44' => ['warning',  'Statut de la Visite Ménage incohérent avec le Formulaire Avant Suivi'],
        'Q-FUA-45' => ['warning',  'Suivi réalisé mais consentement du Questionnaire Base ≠ Oui'],
        // ── Cohorte A — Form 7 (par moustiquaire) ──
        'Q-FUA-20' => ['critical', 'Form 7 : moment du suivi différent de l\'événement'],
        'Q-FUA-21' => ['critical', 'Form 7 : code de la moustiquaire manquant'],
        'Q-FUA-22' => ['critical', 'Form 7 : code absent des moustiquaires distribuées au ménage'],
        'Q-FUA-23' => ['warning',  'Form 7 : numéro et code de la moustiquaire ne correspondent pas'],
        'Q-FUA-24' => ['critical', 'Form 7 : même moustiquaire saisie plusieurs fois'],
        'Q-FUA-25' => ['critical', 'Form 7 : présence de la moustiquaire non renseignée'],
        'Q-FUA-26' => ['warning',  'Form 7 : moustiquaire absente mais état / utilisation renseignés'],
        'Q-FUA-27' => ['critical', 'Form 7 : utilisée la nuit dernière mais non utilisée la semaine'],
        'Q-FUA-28' => ['warning',  'Form 7 : utilisée chaque nuit mais pas la nuit dernière'],
        'Q-FUA-29' => ['warning',  'Form 7 : moustiquaire rangée mais utilisée la nuit dernière'],
        'Q-FUA-30' => ['warning',  'Form 7 : utilisée la nuit dernière sans nombre de dormeurs'],
        'Q-FUA-31' => ['warning',  'Form 7 : même personne sélectionnée plusieurs fois'],
        'Q-FUA-32' => ['warning',  'Form 7 : numéro de personne absent de la liste des membres'],
        'Q-FUA-33' => ['warning',  'Form 7 : trous déclarés mais aucun trou compté'],
        'Q-FUA-34' => ['warning',  'Form 7 : plus de trous réparés que de trous comptés'],
        'Q-FUA-35' => ['warning',  'Form 7 : plus de fiches que de moustiquaires distribuées'],
        'Q-FUA-36' => ['warning',  'Form 7 : ancienneté (Q6) incohérente avec la date de distribution'],
        'Q-FUA-37' => ['warning',  'Form 7 : réponse « Autre » sans précision'],
        'Q-FUA-38' => ['warning',  'Form 7 : utilisée à d\'autres usages sans préciser l\'usage (Q8)'],
        'Q-FUA-39' => ['warning',  'Form 7 : emplacement (Q9) et raison de non-suspension (Q10) incohérents'],
        'Q-FUA-60' => ['warning',  'Form 7 : couchage « Jamais utilisée » (Q11) mais utilisation déclarée'],
        'Q-FUA-61' => ['warning',  'Form 7 : « non disponible la nuit dernière » (Q13) mais trouvée suspendue'],
        'Q-FUA-62' => ['warning',  'Form 7 : nombre de lavages (Q17) nul ou invraisemblable'],
        'Q-FUA-63' => ['warning',  'Form 7 : identifiant du dormeur différent du numéro sélectionné'],
        'Q-FUA-64' => ['critical', 'Form 7 : moustiquaire absente sans son sort (Q7)'],
        'Q-FUA-65' => ['warning',  'Form 7 : moustiquaire non gardée sans raison (Q8.2)'],
        'Q-FUA-66' => ['info',     'Form 7 : « La moustiquaire a-t-elle été vue ? » (Q5.1) non renseignée'],
        'Q-FUA-67' => ['warning',  'Form 7 : trous comptés alors que la moustiquaire n\'a pas été vue'],
        'Q-FUA-68' => ['critical', 'Form 7 : complètement déchirée (Q10) mais Q21 « trous » ≠ Oui'],
        'Q-FUA-69' => ['warning',  'Form 7 : complètement déchirée mais 999 absent de certains champs du comptage'],
        'Q-FUA-70' => ['warning',  'Form 7 : comptage à 999 mais Q10 ≠ « complètement déchirée »'],
        'Q-FUA-71' => ['warning',  'Form 7 : complètement déchirée (999) mais trouvée suspendue au-dessus du couchage'],
        // ── Cohorte A — Form 9 ──
        'Q-FUA-40' => ['warning',  'Form 9 : observation de la moustiquaire non renseignée'],
        'Q-FUA-41' => ['critical', 'Form 9 : utilisée la nuit dernière mais non utilisée la semaine'],
        'Q-FUA-42' => ['warning',  'Form 9 : réponse « Autre » sans précision'],
        'Q-FUA-43' => ['warning',  'Form 9 : moustiquaire non observée mais réponses renseignées'],
        // ── Cohorte A — Membres / Questionnaire Base ──
        // (Q-FUA-50 à 52 supprimées : le formulaire Membres n'a pas de statut ; tous les membres sont ré-enregistrés à chaque suivi)
        'Q-FUA-53' => ['warning',  'Nombre de membres (Quest. Base) ≠ membres enregistrés'],
        // ── Cohorte B — Form 10a / Form 10 ──
        'Q-FUB-01' => ['warning',  'Form 10a / Form 10 saisi pour un ménage hors Cohorte B'],
        'Q-FUB-02' => ['critical', 'Form 10 : moment du suivi différent de l\'événement'],
        'Q-FUB-03' => ['critical', 'Form 10 : date de visite invalide (manquante, future ou antérieure à la baseline)'],
        'Q-FUB-04' => ['critical', 'Form 10 : code de la moustiquaire manquant'],
        'Q-FUB-05' => ['critical', 'Form 10 : code absent des moustiquaires du ménage'],
        'Q-FUB-06' => ['critical', 'Form 10 : même moustiquaire saisie plusieurs fois'],
        'Q-FUB-07' => ['critical', 'Form 10 : moustiquaire déjà prélevée à un suivi précédent'],
        'Q-FUB-08' => ['critical', 'Form 10 : moustiquaire vue mais vérification (Q01) non renseignée'],
        'Q-FUB-09' => ['critical', 'Form 10 : moustiquaire retirée sans code de remplacement'],
        'Q-FUB-10' => ['critical', 'Form 10 : code de remplacement identique au code prélevé'],
        'Q-FUB-11' => ['critical', 'Form 10 : code de remplacement déjà attribué'],
        'Q-FUB-12' => ['warning',  'Form 10 : moustiquaire non vue / non vérifiée mais réponses renseignées'],
        'Q-FUB-13' => ['critical', 'Form 10 : utilisée la nuit dernière mais non utilisée la semaine'],
        'Q-FUB-14' => ['warning',  'Form 10 : utilisée chaque nuit mais pas la nuit dernière'],
        'Q-FUB-15' => ['info',     'Form 10 : moins de fiches que de moustiquaires du ménage'],
        'Q-FUB-16' => ['info',     'Form 10 : « Avez-vous vu cette moustiquaire ? » (Q00) non renseignée'],
        'Q-FUB-17' => ['info',     'Form 10 : « Avez-vous pu retirer la moustiquaire ? » non renseignée'],
        'Q-FUB-18' => ['critical', 'Form 10 : moustiquaire non vue sans son sort'],
        'Q-FUB-19' => ['warning',  'Form 10 : réponse « Autre » sans précision'],
        'Q-FUB-20' => ['warning',  'Form 10 : utilisée à d\'autres usages sans préciser l\'usage (Q8)'],
        'Q-FUB-21' => ['warning',  'Form 10 : moustiquaire non retirée sans raison'],
        'Q-FUB-22' => ['warning',  'Form 10 saisi sans Formulaire Avant retrait (Form 10a)'],
        'Q-FUB-23' => ['critical', 'Form 10a : suivi non réalisé sans raison'],
        'Q-FUB-24' => ['warning',  'Form 10a : suivi non réalisé mais Form 10 saisis'],
        'Q-FUB-25' => ['warning',  'Form 10a : suivi réalisé mais aucun Form 10'],
        'Q-FUB-26' => ['critical', 'Form 10a : date de visite invalide'],
    ];

    private const FU_F7  = 'form_7_suivi_des_moustiquaires_de_ltude';
    private const FU_F9  = 'form_9_autres_moustiquaires_du_mnage';
    private const FU_F10 = 'form_10_suivi_cohorte_b';
    private const FU_F10A = 'form_10a_avant_suivi_cohorte_b';
    private const FU_MEM = 'section_1_membres_du_mnage';

    /** Code attendu de la fenêtre de suivi (fu_number / attrition_followup_evt / cb_followup_event) */
    private const FU_A_EVENT_CODE = [
        'suivi_6_mois_cohor_arm_1' => '1', 'suivi_12_mois_coho_arm_1' => '2',
        'suivi_24_mois_coho_arm_1' => '3', 'suivi_36_mois__coh_arm_1' => '4',
    ];
    private const FU_B_EVENT_CODE = [
        'suivi_6_mois_cohor_arm_1b' => '1', 'suivi_12_mois_coho_arm_1b' => '2', 'suivi_18_mois_coho_arm_1' => '3',
        'suivi_24_mois_coho_arm_1b' => '4', 'suivi_36_mois_coho_arm_1' => '5',
    ];
    private const FU_NOTDONE_LABELS = [
        '1' => 'répondant absent/indisponible', '2' => 'refus', '3' => 'répondant malade/incapable',
        '4' => 'ménage déménagé et introuvable', '99' => 'autre',
    ];
    private const FU_NOT_USED_WEEK = ['4', '5'];   // « Non utilisée la semaine dernière » / « Jamais utilisée »

    // ── Helpers ──────────────────────────────────────────────────────────────

    private static function fuNorm(?string $code): string
    {
        return strtoupper(preg_replace('/\s+/', '', (string) $code));
    }

    private static function fuFilled(array $r, array $fields): bool
    {
        foreach ($fields as $f) {
            if (($r[$f] ?? '') !== '') return true;
        }
        return false;
    }

    /** Codes cochés d'un champ checkbox REDCap (export flat : champ___code = '1') */
    private static function fuChecked(array $r, string $field): array
    {
        $out = [];
        $prefix = $field . '___';
        foreach ($r as $k => $v) {
            if ($v === '1' && str_starts_with((string) $k, $prefix)) $out[] = substr($k, strlen($prefix));
        }
        return $out;
    }

    /** Moustiquaires de l'étude distribuées à la baseline : [household_id => [instance => code normalisé]] */
    private static function fuBaselineNets(array $studyNetRaw): array
    {
        $out = [];
        foreach ($studyNetRaw as $r) {
            if (($r['redcap_repeat_instrument'] ?? '') !== 'section_5_moustiquaires_imprgnes_dinsecticide_appa') continue;
            if (($r['redcap_event_name'] ?? 'baseline_et_distri_arm_1') !== 'baseline_et_distri_arm_1') continue;
            if (($r['household_id'] ?? '') === '' || ($r['redcap_repeat_instance'] ?? '') === '') continue;
            $out[$r['household_id']][(string) $r['redcap_repeat_instance']] = self::fuNorm($r['net_identifier_man'] ?? '');
        }
        return $out;
    }

    /** Nombre de membres enregistrés à la baseline : [household_id => n] */
    private static function fuBaselineMembers(array $memberRaw): array
    {
        $out = [];
        foreach ($memberRaw as $r) {
            if (($r['redcap_repeat_instrument'] ?? '') !== self::FU_MEM || ($r['redcap_repeat_instance'] ?? '') === '') continue;
            if (($r['redcap_event_name'] ?? 'baseline_et_distri_arm_1') !== 'baseline_et_distri_arm_1') continue;
            $out[$r['household_id']] = ($out[$r['household_id']] ?? 0) + 1;
        }
        return $out;
    }

    /** Problème de date : null si la date est valide */
    private static function fuDateIssue(string $date, string $baselineDate): ?string
    {
        if ($date === '') return 'date manquante';
        if ($date > now()->toDateString()) return "date dans le futur ({$date})";
        if ($baselineDate !== '' && $date <= $baselineDate) return "date ({$date}) antérieure ou égale à la visite baseline ({$baselineDate})";
        return null;
    }

    /**
     * Code de l'option Q10 « Moustiquaire complètement déchirée (inutilisable) » du Form 7b,
     * retrouvé par son libellé dans le dictionnaire REDCap. null tant que l'option n'est pas publiée.
     */
    private function fuTornCode(): ?string
    {
        static $code = false;
        if ($code === false) {
            $code = $this->redcap->choiceCodeByLabel('net_not_hanging_reason', '/compl[eè]tement\s+d[ée]chir/iu');
        }
        return $code;
    }

    private static function fuEventLabel(string $event): string
    {
        return self::EVENT_LABELS[$event] ?? $event;
    }

    // ══════════════════════════════════════════════════════════════════════════
    // COHORTE A
    // ══════════════════════════════════════════════════════════════════════════

    private function checkCohortAFollowUp(array $raw, Collection $visits, string $event, array $baseNets, array $baseMembers): array
    {
        $expected = self::FU_A_EVENT_CODE[$event] ?? null;
        if ($expected === null) return [];
        $evLabel = self::fuEventLabel($event);

        $rows = collect($raw)->filter(fn($r) => ($r['household_id'] ?? '') !== '');
        $main = $rows->filter(fn($r) => ($r['redcap_repeat_instrument'] ?? '') === '')->keyBy('household_id');
        $rep  = fn(string $i) => $rows->filter(fn($r) =>
            ($r['redcap_repeat_instrument'] ?? '') === $i && ($r['redcap_repeat_instance'] ?? '') !== '')->groupBy('household_id');
        $f7ByHh  = $rep(self::FU_F7);
        $f9ByHh  = $rep(self::FU_F9);
        $memByHh = $rep(self::FU_MEM);

        $avantFields  = ['fu_date', 'fu_hh_present', 'fu_done', 'fu_number'];
        $visiteFields = ['a_date_visite_id', 'visit_status', 'a_initiales_id'];
        $qbFields     = ['b_date_visit', 'consent_accepted', 'hh_members_n'];

        $ids = $main->keys()->merge($f7ByHh->keys())->merge($f9ByHh->keys())->merge($memByHh->keys())->unique();
        $results = [];

        foreach ($ids as $id) {
            $hh  = $this->visitOf($visits, $id) ?? [];
            $m   = $main->get($id, []);
            $f7  = $f7ByHh->get($id, collect());
            $f9  = $f9ByHh->get($id, collect());
            $mem = $memByHh->get($id, collect());

            $hasAvant  = self::fuFilled($m, $avantFields);
            $hasNetFrm = $f7->isNotEmpty() || $f9->isNotEmpty();
            $hasVisite = self::fuFilled($m, $visiteFields);
            $hasQb     = self::fuFilled($m, $qbFields);
            if (!$hasAvant && !$hasNetFrm && !$hasVisite && !$hasQb && $mem->isEmpty()) continue;

            $ctx = fn(string $form, array $extra = []) => array_merge([
                'event'        => $event,
                'form'         => $form,
                'household_id' => $id,
                'tablet'       => ($m['a_tablette_id'] ?? '') ?: ($hh['a_tablette_id'] ?? ''),
                'initials'     => strtoupper(($m['a_initiales_id'] ?? '') ?: (($f7->first()['a_fw_initials'] ?? '') ?: ($hh['a_initiales_id'] ?? ''))),
            ], $extra);

            // ── Ménage hors Cohorte A ──
            if (($hh['consent_accepted'] ?? '') !== '1' || ($hh['study_cohort'] ?? '') !== '1') {
                if ($hasAvant || $hasNetFrm) {
                    $cohort = match ($hh['study_cohort'] ?? '') { '2' => 'Cohorte B', '1' => 'Cohorte A (non consenti)', default => 'inconnu à la baseline' };
                    $results[] = $this->q('Q-FUA-01', 'warning',
                        self::FU_QUERY_CODES['Q-FUA-01'][1],
                        "Au {$evLabel}, des formulaires réservés à la Cohorte A (Avant Suivi, Form 7 ou Form 9) sont saisis pour le ménage {$id}, qui n'est pas un ménage consenti de la Cohorte A ({$cohort}). Les ménages de la Cohorte B ne remplissent que le Form 10a et le Form 10.",
                        "Vérifier l'identifiant du ménage saisi. S'il s'agit d'une erreur de ménage, déplacer ou supprimer ces formulaires ; s'il s'agit d'un ménage Cohorte B, saisir le Form 10a et le Form 10 à la place.",
                        $ctx('formulaire_avant_suivi', ['field' => 'study_cohort (baseline)', 'value' => $cohort]));
                }
                continue;
            }

            $fuDone   = $m['fu_done'] ?? '';
            $netsExp  = count($baseNets[$id] ?? []);
            // Form 9 piloté par Q29 / Q30 du Questionnaire Base (le Form 8 n'est plus rempli)
            $otherYes = ($m['moustiquaire'] ?? '') === '1';
            $otherN   = (int) ($m['nb_moustiquaires'] ?? 0);
            $baseDate = $hh['a_date_visite_id'] ?? '';

            // ── Formulaire Avant Suivi ──
            if (!$hasAvant || $fuDone === '') {
                $results[] = $this->q('Q-FUA-02', 'warning', self::FU_QUERY_CODES['Q-FUA-02'][1],
                    "Au {$evLabel}, des données existent pour le ménage {$id} mais la question Q5 du Formulaire Avant Suivi (« Êtes-vous en mesure de faire le suivi ? », fu_done) n'est pas renseignée. Le statut du suivi ne peut pas être déterminé.",
                    "Compléter le Formulaire Avant Suivi (Q1 à Q5) pour ce ménage.",
                    $ctx('formulaire_avant_suivi', ['field' => 'fu_done', 'value' => 'vide']));
            }
            if (($m['fu_number'] ?? '') !== '' && $m['fu_number'] !== $expected) {
                $results[] = $this->q('Q-FUA-03', 'critical', self::FU_QUERY_CODES['Q-FUA-03'][1],
                    "Ménage {$id} : la fenêtre de suivi déclarée (fu_number = {$m['fu_number']}) ne correspond pas à l'événement REDCap {$evLabel} (code attendu {$expected}). Les données ont probablement été saisies dans le mauvais événement.",
                    "Vérifier le moment réel du suivi : corriger fu_number, ou déplacer les données vers le bon événement.",
                    $ctx('formulaire_avant_suivi', ['field' => 'fu_number', 'value' => "{$m['fu_number']} (attendu {$expected})"]));
            }
            if ($hasAvant && ($issue = self::fuDateIssue($m['fu_date'] ?? '', $baseDate))) {
                $results[] = $this->q('Q-FUA-04', 'critical', self::FU_QUERY_CODES['Q-FUA-04'][1],
                    "Ménage {$id}, Formulaire Avant Suivi ({$evLabel}) : {$issue}.",
                    "Corriger la date de visite du suivi (fu_date).",
                    $ctx('formulaire_avant_suivi', ['field' => 'fu_date', 'value' => $m['fu_date'] ?? 'vide', 'extra' => "Baseline : " . ($baseDate ?: '—')]));
            }
            if ($fuDone === '0' && ($m['fu_notdone_reason'] ?? '') === '') {
                $results[] = $this->q('Q-FUA-05', 'critical', self::FU_QUERY_CODES['Q-FUA-05'][1],
                    "Ménage {$id} : le suivi est déclaré non réalisé (fu_done = Non) mais la raison (Q6, fu_notdone_reason) n'est pas renseignée.",
                    "Renseigner la raison de non-réalisation du suivi (absence, refus, maladie, autre).",
                    $ctx('formulaire_avant_suivi', ['field' => 'fu_notdone_reason', 'value' => 'vide']));
            }
            if ($fuDone === '0' && ($m['fu_notdone_reason'] ?? '') === '99' && trim((string) ($m['fu_notdone_reason_oth'] ?? '')) === '') {
                $results[] = $this->q('Q-FUA-19', 'warning', self::FU_QUERY_CODES['Q-FUA-19'][1],
                    "Ménage {$id} : le suivi n'a pas pu être réalisé pour une raison « Autre » (Q6 = 99) mais la précision (Q6.1, fu_notdone_reason_oth) n'est pas saisie.",
                    "Saisir la raison précise, ou choisir la modalité correspondante (absent, refus, malade, déménagé introuvable).",
                    $ctx('formulaire_avant_suivi', ['field' => 'fu_notdone_reason_oth', 'value' => 'vide']));
            }
            // Visite Ménage (1.2.2 visit_status, pré-rempli avec la valeur de la baseline) vs Avant Suivi
            $vs = (string) ($m['visit_status'] ?? '');
            if ($vs !== '' && $fuDone !== '' && (($vs === '1') !== ($fuDone === '1'))) {
                $vsLbl = ['0' => 'destinataire absent', '1' => 'présent et consentant', '2' => 'présent mais refus', '3' => 'ménage déménagé'][$vs] ?? $vs;
                $results[] = $this->q('Q-FUA-44', 'warning', self::FU_QUERY_CODES['Q-FUA-44'][1],
                    "Ménage {$id} : la Visite Ménage indique « {$vsLbl} » (visit_status = {$vs}) alors que le Formulaire Avant Suivi déclare le suivi " . ($fuDone === '1' ? 'réalisé' : 'non réalisé') . " (Q5 = " . ($fuDone === '1' ? 'Oui' : 'Non') . "). Le statut de visite est pré-rempli avec la valeur de la baseline et n'a peut-être pas été mis à jour.",
                    "Mettre à jour le statut de la Visite Ménage (1.2.2) selon la situation réelle au suivi, ou corriger Q5.",
                    $ctx('form_1a_visite_menage', ['field' => 'visit_status / fu_done', 'value' => "{$vs} / {$fuDone}"]));
            }
            if ($fuDone === '1' && $hasQb && ($m['consent_accepted'] ?? '') !== '1') {
                $results[] = $this->q('Q-FUA-45', 'warning', self::FU_QUERY_CODES['Q-FUA-45'][1],
                    "Ménage {$id} : le suivi est réalisé mais le consentement du Questionnaire Base de cet événement n'est pas « Oui » (consent_accepted = " . (($m['consent_accepted'] ?? '') ?: 'vide') . "). Dans REDCap, la liste des membres et Q29/Q30 ne s'affichent que si le consentement est Oui.",
                    "Corriger le consentement du Questionnaire Base au suivi, ou le statut du suivi.",
                    $ctx('questionnaire_base', ['field' => 'consent_accepted', 'value' => ($m['consent_accepted'] ?? '') ?: 'vide']));
            }
            if ($fuDone === '1' && ($m['fu_notdone_reason'] ?? '') !== '') {
                $results[] = $this->q('Q-FUA-06', 'warning', self::FU_QUERY_CODES['Q-FUA-06'][1],
                    "Ménage {$id} : le suivi est déclaré réalisé (fu_done = Oui) mais une raison de non-réalisation est renseignée (fu_notdone_reason = {$m['fu_notdone_reason']}). Q6 n'est affichée que si Q5 = Non : la valeur est restée après un changement de réponse.",
                    "Effacer la raison de non-réalisation si le suivi a bien été réalisé, ou corriger fu_done.",
                    $ctx('formulaire_avant_suivi', ['field' => 'fu_done / fu_notdone_reason', 'value' => "fu_done=1, fu_notdone_reason={$m['fu_notdone_reason']}"]));
            }
            if (($m['fu_hh_present'] ?? '') === '0' && $fuDone === '1') {
                $results[] = $this->q('Q-FUA-07', 'warning', self::FU_QUERY_CODES['Q-FUA-07'][1],
                    "Ménage {$id} : le ménage est déclaré absent (fu_hh_present = Absent) mais le suivi est déclaré réalisé (fu_done = Oui).",
                    "Vérifier la disponibilité du ménage et corriger l'une des deux réponses.",
                    $ctx('formulaire_avant_suivi', ['field' => 'fu_hh_present / fu_done', 'value' => 'fu_hh_present=0, fu_done=1']));
            }
            // Suivi non réalisé : un Form 7b est quand même rempli pour chaque moustiquaire afin d'en
            // préciser la situation (normal). Contradiction seulement si une moustiquaire y est décrite
            // comme présente (emplacement, utilisation…) ou si une autre moustiquaire est observée (Form 9).
            if ($fuDone === '0') {
                $presentNets  = $f7->where('net_present', '1');
                $observedOth  = $f9->where('other_household_nets', '1');
                if ($presentNets->isNotEmpty() || $observedOth->isNotEmpty()) {
                    $what = [];
                    if ($presentNets->isNotEmpty()) {
                        $what[] = $presentNets->count() . ' moustiquaire(s) de l\'étude décrite(s) comme présente(s) dans le Form 7b ('
                            . $presentNets->map(fn($r) => ($r['fu_itn_id_saisie'] ?? '') ?: ('n° ' . ($r['fu_num_hh_itn'] ?? '?')))->implode(', ') . ')';
                    }
                    if ($observedOth->isNotEmpty()) {
                        $what[] = $observedOth->count() . ' autre(s) moustiquaire(s) observée(s) dans le Form 9';
                    }
                    $results[] = $this->q('Q-FUA-08', 'warning', self::FU_QUERY_CODES['Q-FUA-08'][1],
                        "Ménage {$id} : le suivi est déclaré non réalisé (Q5 = Non, raison : " . (self::FU_NOTDONE_LABELS[$m['fu_notdone_reason'] ?? ''] ?? (($m['fu_notdone_reason'] ?? '') ?: 'non renseignée')) . ") mais " . implode(' et ', $what) . ", avec emplacement / utilisation renseignés. Les deux sont contradictoires.",
                        "Si le suivi a bien eu lieu, corriger Q5 à Oui ; sinon décrire la situation de chaque moustiquaire sans les réponses d'observation (ménage non suivi).",
                        $ctx('formulaire_avant_suivi', ['field' => 'fu_done / net_present', 'value' => '0 / ' . $presentNets->count() . ' présente(s)']));
                }
            }
            // Q3.1 ne s'affiche que si le ménage n'est plus au même emplacement (Q3 = Non)
            if (($m['fu_hh_same_location'] ?? '') === '0' && (($m['fu_hh_lat'] ?? '') === '' || ($m['fu_hh_long'] ?? '') === '')) {
                $results[] = $this->q('Q-FUA-09', 'warning', self::FU_QUERY_CODES['Q-FUA-09'][1],
                    "Ménage {$id} : le ménage n'est plus au même emplacement (Q3 = Non) mais la latitude et/ou la longitude du nouvel emplacement (Q3.1) ne sont pas renseignées.",
                    "Relever les coordonnées GPS du nouvel emplacement lors de la prochaine visite ou les compléter si elles ont été notées.",
                    $ctx('formulaire_avant_suivi', ['field' => 'fu_hh_lat / fu_hh_long', 'value' => 'vide']));
            }
            if (($m['autre_moustiquaire'] ?? '') === '1') {
                $sources = ['oth_net_src_anc', 'oth_net_src_vacc', 'oth_net_src_hf', 'oth_net_src_school',
                            'oth_net_src_friend', 'oth_net_src_pharm', 'oth_net_src_market', 'oth_net_source'];
                $noNumber = (int) ($m['nb_total_moustiquaire'] ?? 0) <= 0;
                $noSource = !collect($sources)->contains(fn($f) => ($m[$f] ?? '') === '1');
                if ($noNumber || $noSource) {
                    $what = implode(' et ', array_filter([$noNumber ? 'le nombre (Q7) est vide ou nul' : '', $noSource ? 'aucune source n\'est cochée Oui' : '']));
                    $results[] = $this->q('Q-FUA-10', 'warning', self::FU_QUERY_CODES['Q-FUA-10'][1],
                        "Ménage {$id} : le foyer déclare s'être procuré des moustiquaires depuis la baseline (autre_moustiquaire = Oui) mais {$what}.",
                        "Compléter le nombre de moustiquaires obtenues et leur(s) source(s).",
                        $ctx('formulaire_avant_suivi', ['field' => 'nb_total_moustiquaire / oth_net_src_*', 'value' => 'nb=' . (($m['nb_total_moustiquaire'] ?? '') ?: 'vide')]));
                }
            }

            // ── Form 7b : une fiche par moustiquaire de l'étude, que le suivi soit réalisé ou non ──
            if (($fuDone === '1' || $fuDone === '0') && $f7->count() < $netsExp) {
                $results[] = $this->q('Q-FUA-14', 'critical', self::FU_QUERY_CODES['Q-FUA-14'][1],
                    "Ménage {$id} : {$f7->count()} Form 7b saisi(s) au {$evLabel} pour {$netsExp} moustiquaire(s) de l'étude distribuée(s) à la baseline (suivi " . ($fuDone === '1' ? 'réalisé' : 'non réalisé') . "). Chaque moustiquaire doit avoir sa fiche Form 7b précisant sa situation, même si le suivi n'a pas pu être réalisé.",
                    "Saisir un Form 7b pour chaque moustiquaire manquante.",
                    $ctx(self::FU_F7, ['field' => 'form_7 (nombre)', 'value' => "Saisi : {$f7->count()}  |  Distribué : {$netsExp}"]));
            }

            // ── Complétude des formulaires (suivi réalisé) ──
            if ($fuDone === '1') {
                if (!$hasVisite) {
                    $results[] = $this->q('Q-FUA-11', 'warning', self::FU_QUERY_CODES['Q-FUA-11'][1],
                        "Ménage {$id} : le suivi {$evLabel} est réalisé mais le formulaire Visite Ménage n'est pas rempli à cet événement.",
                        "Remplir le formulaire Visite Ménage (date, agent, tablette, GPS, statut de visite).",
                        $ctx('form_1a_visite_menage', ['field' => 'a_date_visite_id / visit_status', 'value' => 'vide']));
                }
                if (!$hasQb) {
                    $results[] = $this->q('Q-FUA-12', 'warning', self::FU_QUERY_CODES['Q-FUA-12'][1],
                        "Ménage {$id} : le suivi {$evLabel} est réalisé mais le Questionnaire Base n'est pas rempli à cet événement.",
                        "Remplir le Questionnaire Base du suivi.",
                        $ctx('questionnaire_base', ['field' => 'b_date_visit / hh_members_n', 'value' => 'vide']));
                }
                // À chaque suivi, tous les membres actuels du ménage sont enregistrés à nouveau
                if ($mem->isEmpty() && ($m['consent_accepted'] ?? '') === '1') {
                    $results[] = $this->q('Q-FUA-13', 'warning', self::FU_QUERY_CODES['Q-FUA-13'][1],
                        "Ménage {$id} : le suivi {$evLabel} est réalisé mais aucun membre du ménage n'est enregistré à cet événement. À chaque suivi, tous les membres du ménage doivent être enregistrés à nouveau.",
                        "Saisir la liste complète des membres actuels du ménage (une instance par membre).",
                        $ctx(self::FU_MEM, ['field' => 'section_1 (nombre)', 'value' => '0 membre']));
                }
                if ($hasQb && ($m['consent_accepted'] ?? '') === '1' && ($m['moustiquaire'] ?? '') === '') {
                    $results[] = $this->q('Q-FUA-15', 'critical', self::FU_QUERY_CODES['Q-FUA-15'][1],
                        "Ménage {$id} : le suivi {$evLabel} est réalisé mais la question Q29 du Questionnaire Base (« Le ménage possède-t-il des moustiquaires pour dormir dessous ? », moustiquaire) n'est pas renseignée. Le nombre de Form 9 attendus ne peut pas être déterminé.",
                        "Renseigner Q29 (moustiquaire) et, si Oui, Q30 (nb_moustiquaires), puis saisir un Form 9 par moustiquaire.",
                        $ctx('questionnaire_base', ['field' => 'moustiquaire', 'value' => 'vide']));
                }
                if ($otherYes && $otherN > 0 && $f9->count() < $otherN) {
                    $results[] = $this->q('Q-FUA-16', 'warning', self::FU_QUERY_CODES['Q-FUA-16'][1],
                        "Ménage {$id} : {$otherN} moustiquaire(s) déclarée(s) en Q30 du Questionnaire Base mais seulement {$f9->count()} Form 9 saisi(s).",
                        "Saisir un Form 9 pour chaque moustiquaire déclarée, ou corriger le nombre déclaré en Q30 (nb_moustiquaires).",
                        $ctx(self::FU_F9, ['field' => 'nb_moustiquaires / form_9 (nombre)', 'value' => "Déclaré : {$otherN}  |  Saisi : {$f9->count()}"]));
                }
            }
            if (!$otherYes && $f9->isNotEmpty()) {
                $results[] = $this->q('Q-FUA-17', 'warning', self::FU_QUERY_CODES['Q-FUA-17'][1],
                    "Ménage {$id} : {$f9->count()} Form 9 saisi(s) alors que Q29 du Questionnaire Base n'indique pas de moustiquaires (moustiquaire = " . (($m['moustiquaire'] ?? '') ?: 'vide') . ").",
                    "Corriger Q29 à Oui (avec le nombre en Q30) si le ménage possède des moustiquaires, sinon supprimer les Form 9.",
                    $ctx(self::FU_F9, ['field' => 'moustiquaire', 'value' => ($m['moustiquaire'] ?? '') ?: 'vide']));
            }
            if ($otherYes && $otherN <= 0) {
                $results[] = $this->q('Q-FUA-18', 'warning', self::FU_QUERY_CODES['Q-FUA-18'][1],
                    "Ménage {$id} : Q29 du Questionnaire Base indique que le ménage possède des moustiquaires (Oui) mais leur nombre (Q30, nb_moustiquaires) est vide ou nul.",
                    "Renseigner le nombre de moustiquaires (Q30).",
                    $ctx('questionnaire_base', ['field' => 'nb_moustiquaires', 'value' => ($m['nb_moustiquaires'] ?? '') ?: 'vide']));
            }

            // ── Form 7 (par moustiquaire) ──
            $results = array_merge($results, $this->checkForm7($f7, $id, $event, $expected, $baseNets[$id] ?? [], $baseDate, $ctx,
                max($mem->count(), $baseMembers[$id] ?? 0, (int) ($m['hh_members_n'] ?? 0))));

            // ── Form 9 ──
            foreach ($f9 as $r) {
                $inst = $r['redcap_repeat_instance'];
                if ($otherYes && ($r['other_household_nets'] ?? '') === '') {
                    $results[] = $this->q('Q-FUA-40', 'warning', self::FU_QUERY_CODES['Q-FUA-40'][1],
                        "Ménage {$id}, Form 9 #{$inst} : la question « Pouvez-vous me montrer la moustiquaire ? » (other_household_nets) n'est pas renseignée.",
                        "Indiquer si la moustiquaire a été observée, puis compléter la fiche.",
                        $ctx(self::FU_F9, ['instance' => $inst, 'field' => 'other_household_nets', 'value' => 'vide']));
                }
                $obs = (string) ($r['other_household_nets'] ?? '');
                if ($obs === '0' && self::fuFilled($r, ['fw_other_net_brand', 'other_net_current_location', 'other_net_used_last_night', 'other_net_use_lastweek', 'other_net_ever_washed'])) {
                    $results[] = $this->q('Q-FUA-43', 'warning', self::FU_QUERY_CODES['Q-FUA-43'][1],
                        "Ménage {$id}, Form 9 #{$inst} : la moustiquaire n'a pas été observée (Q111 = Non observée) mais des réponses sur sa marque, son emplacement ou son utilisation sont enregistrées. Dans REDCap, ces questions ne s'affichent que si la moustiquaire est observée.",
                        "Vérifier Q111 : si la moustiquaire a été observée, corriger à « Observée » ; sinon effacer les réponses masquées.",
                        $ctx(self::FU_F9, ['instance' => $inst, 'field' => 'other_household_nets', 'value' => '0, réponses présentes']));
                }
                if ($obs === '1') {
                    foreach ([
                        ['fw_other_net_brand', '96', 'other_net_brand_other', 'Q112 (marque)'],
                        ['fw_other_net_color', '4', 'other_net_color_other', 'Q114 (couleur)'],
                        ['other_net_obtain_place', '12', 'oth_net_source_other', "Q118 (lieu d'obtention)"],
                        ['fw_oth_net_not_hg_reason', '8', 'fw_oth_net_not_hg_other', 'Q121a (raison de non-suspension)'],
                        ['other_net_not_used_reason', '11', 'other_net_not_used_other', 'Q123 (raison de non-utilisation)'],
                    ] as [$f, $code, $txt, $qLbl]) {
                        if (($r[$f] ?? '') === $code && trim((string) ($r[$txt] ?? '')) === '') {
                            $results[] = $this->q('Q-FUA-42', 'warning', self::FU_QUERY_CODES['Q-FUA-42'][1],
                                "Ménage {$id}, Form 9 #{$inst} : {$qLbl} = « Autre » mais la précision ({$txt}) n'est pas saisie.",
                                "Saisir la précision demandée.",
                                $ctx(self::FU_F9, ['instance' => $inst, 'field' => $txt, 'value' => 'vide']));
                        }
                    }
                }
                if (($r['other_net_used_last_night'] ?? '') === '1' && in_array($r['other_net_use_lastweek'] ?? '', self::FU_NOT_USED_WEEK, true)) {
                    $results[] = $this->q('Q-FUA-41', 'critical', self::FU_QUERY_CODES['Q-FUA-41'][1],
                        "Ménage {$id}, Form 9 #{$inst} : quelqu'un a dormi sous la moustiquaire la nuit dernière (Q122 = Oui) mais elle est déclarée non utilisée la semaine dernière (Q125 = {$r['other_net_use_lastweek']}).",
                        "Corriger l'une des deux réponses.",
                        $ctx(self::FU_F9, ['instance' => $inst, 'field' => 'other_net_used_last_night / other_net_use_lastweek', 'value' => "1 / {$r['other_net_use_lastweek']}"]));
                }
            }

            // ── Questionnaire Base : nombre de membres = membres enregistrés au suivi ──
            $declared = $m['hh_members_n'] ?? '';
            if ($declared !== '' && $mem->isNotEmpty() && (int) $declared !== $mem->count()) {
                $results[] = $this->q('Q-FUA-53', 'warning', self::FU_QUERY_CODES['Q-FUA-53'][1],
                    "Ménage {$id} : le Questionnaire Base du {$evLabel} déclare {$declared} membre(s) (hh_members_n) alors que {$mem->count()} membre(s) sont enregistrés dans la liste des membres à cet événement.",
                    "Corriger hh_members_n ou compléter / corriger la liste des membres.",
                    $ctx('questionnaire_base', ['field' => 'hh_members_n / section_1 (nombre)', 'value' => "Déclaré : {$declared}  |  Liste : {$mem->count()}"]));
            }
        }
        return $results;
    }

    private function checkForm7(Collection $f7, string $id, string $event, string $expected, array $nets, string $baseDate, \Closure $ctx, int $maxMember): array
    {
        $results = [];
        $codesSeen = [];
        $numsSeen  = [];
        $dupReported = false;
        // Fiches par code (repérage des doublons) et moustiquaires distribuées sans fiche
        $presLbl  = ['1' => 'présente', '0' => 'absente', '' => 'présence non renseignée'];
        $byCode   = $f7->groupBy(fn($r) => self::fuNorm($r['fu_itn_id_saisie'] ?? ''));
        $noSheet  = array_values(array_filter($nets, fn($n) => $n !== '' && !$byCode->has($n)));
        $dupInfo  = function (string $code, string $inst) use ($byCode, $presLbl, $noSheet) {
            $others = ($byCode->get($code) ?? collect())->reject(fn($o) => (string) $o['redcap_repeat_instance'] === (string) $inst);
            if ($code === '' || $others->isEmpty()) return '';
            return ' Attention : cette fiche est un doublon — la même moustiquaire est aussi saisie en '
                . $others->map(fn($o) => "fiche n°{$o['redcap_repeat_instance']} (" . $presLbl[$o['net_present'] ?? ''] . ')')->implode(', ') . '.'
                . ($noSheet ? ' Moustiquaire(s) distribuée(s) sans fiche : ' . implode(', ', $noSheet) . ' — cette fiche la concerne peut-être (numéro mal sélectionné).' : '');
        };

        foreach ($f7 as $r) {
            $inst  = $r['redcap_repeat_instance'];
            $code  = self::fuNorm($r['fu_itn_id_saisie'] ?? '');
            $num   = (string) ($r['fu_num_hh_itn'] ?? '');
            $netId = $code !== '' ? $code : ($num !== '' ? "n° {$num}" : '?');
            // Le numéro de fiche (instance REDCap) est toujours indiqué : un ménage peut avoir deux fiches pour un même code
            $label = "{$netId} · fiche n°{$inst}";
            $c     = fn(string $field, string $value) => $ctx(self::FU_F7, [
                'instance' => $inst, 'field' => $field, 'value' => $value,
                'extra'    => "ID filet : {$netId} | Fiche n°{$inst} | Date : " . (($r['afw_date'] ?? '') ?: '—'),
                'initials' => strtoupper(($r['a_fw_initials'] ?? '') ?: $ctx(self::FU_F7)['initials']),
            ]);
            $present = $r['net_present'] ?? '';
            $used    = $r['net_used_last_night'] ?? '';
            $use7    = $r['itn_utilisation_7j'] ?? '';

            if (($r['attrition_followup_evt'] ?? '') !== '' && $r['attrition_followup_evt'] !== $expected) {
                $results[] = $this->q('Q-FUA-20', 'critical', self::FU_QUERY_CODES['Q-FUA-20'][1],
                    "Ménage {$id}, Form 7 ({$label}) : le moment du suivi déclaré (attrition_followup_evt = {$r['attrition_followup_evt']}) ne correspond pas à l'événement REDCap (code attendu {$expected}).",
                    "Corriger le moment du suivi ou déplacer la fiche vers le bon événement.",
                    $c('attrition_followup_evt', "{$r['attrition_followup_evt']} (attendu {$expected})"));
            }
            if (($issue = self::fuDateIssue($r['afw_date'] ?? '', $baseDate)) && ($r['afw_date'] ?? '') !== '') {
                $results[] = $this->q('Q-FUA-04', 'critical', self::FU_QUERY_CODES['Q-FUA-04'][1],
                    "Ménage {$id}, Form 7 ({$label}) : {$issue}.",
                    "Corriger la date de suivi (afw_date).",
                    $c('afw_date', $r['afw_date']));
            }
            if ($code === '') {
                $results[] = $this->q('Q-FUA-21', 'critical', self::FU_QUERY_CODES['Q-FUA-21'][1],
                    "Ménage {$id}, Form 7 #{$inst} : le code de la moustiquaire (fu_itn_id_saisie) n'est pas saisi. Sans code, la moustiquaire ne peut pas être reliée à la distribution.",
                    "Saisir le code imprimé sur l'étiquette de la moustiquaire.",
                    $c('fu_itn_id_saisie', 'vide'));
            } elseif (!empty($nets) && !in_array($code, $nets, true)) {
                $results[] = $this->q('Q-FUA-22', 'critical', self::FU_QUERY_CODES['Q-FUA-22'][1],
                    "Ménage {$id}, Form 7 #{$inst} : le code {$code} ne fait pas partie des moustiquaires distribuées à ce ménage à la baseline (" . implode(', ', array_filter($nets)) . ").",
                    "Vérifier le code sur l'étiquette (erreur de frappe probable) et le corriger.",
                    $c('fu_itn_id_saisie', $code));
            } elseif ($num !== '' && isset($nets[$num]) && $nets[$num] !== '' && $nets[$num] !== $code) {
                $results[] = $this->q('Q-FUA-23', 'warning', self::FU_QUERY_CODES['Q-FUA-23'][1],
                    "Ménage {$id}, Form 7 #{$inst} : la moustiquaire n° {$num} correspond au code {$nets[$num]} à la baseline, mais le code saisi est {$code}.",
                    "Corriger le numéro de la moustiquaire (fu_num_hh_itn) ou le code saisi.",
                    $c('fu_num_hh_itn / fu_itn_id_saisie', "n° {$num} / {$code}"));
            }
            if (!$dupReported && (($code !== '' && isset($codesSeen[$code])) || ($num !== '' && isset($numsSeen[$num])))) {
                $dupReported = true;
                $dups = $code !== '' && isset($codesSeen[$code]) ? $byCode->get($code) : $f7->where('fu_num_hh_itn', $num);
                $results[] = $this->q('Q-FUA-24', 'critical', self::FU_QUERY_CODES['Q-FUA-24'][1],
                    "Ménage {$id} : la moustiquaire {$netId} est saisie dans plusieurs Form 7 au même suivi : "
                    . $dups->map(fn($o) => "fiche n°{$o['redcap_repeat_instance']} (" . $presLbl[$o['net_present'] ?? ''] . ')')->implode(', ') . '.'
                    . ($noSheet ? ' Moustiquaire(s) distribuée(s) sans fiche : ' . implode(', ', $noSheet) . ' — une des fiches la concerne probablement (numéro mal sélectionné en Q3).' : ''),
                    "Identifier la fiche en trop : corriger son numéro de moustiquaire (Q3) si elle concerne une autre moustiquaire, sinon la supprimer.",
                    $c('fu_num_hh_itn / fu_itn_id_saisie', $netId));
            }
            if ($code !== '') $codesSeen[$code] ??= $inst;
            if ($num !== '')  $numsSeen[$num]   ??= $inst;

            if ($present === '') {
                $results[] = $this->q('Q-FUA-25', 'critical', self::FU_QUERY_CODES['Q-FUA-25'][1],
                    "Ménage {$id}, Form 7 ({$label}) : la question Q5 « La moustiquaire est-elle toujours présente ? » (net_present) n'est pas renseignée. Toute la suite de la fiche en dépend.",
                    "Renseigner net_present puis compléter la fiche.",
                    $c('net_present', 'vide'));
                continue;
            }
            // « Autre » coché sans précision (Q7.1, Q8.1, Q10.1, Q13.1, Q30.1)
            $otherMissing = function (string $qLabel, string $txtField, string $codeLabel) use (&$results, $id, $label, $c) {
                $results[] = $this->q('Q-FUA-37', 'warning', self::FU_QUERY_CODES['Q-FUA-37'][1],
                    "Ménage {$id}, Form 7 ({$label}) : {$qLabel} = « {$codeLabel} » mais la précision ({$txtField}) n'est pas saisie.",
                    "Saisir la précision demandée, ou choisir la modalité correspondante si elle existe.",
                    $c($txtField, 'vide'));
            };
            $blank = fn(string $f) => trim((string) ($r[$f] ?? '')) === '';

            if ($present === '0') {
                $reason = (string) ($r['net_absence_reason'] ?? '');
                if ($reason === '') {
                    $results[] = $this->q('Q-FUA-64', 'critical', self::FU_QUERY_CODES['Q-FUA-64'][1],
                        "Ménage {$id}, Form 7 ({$label}) : la moustiquaire n'est plus dans le ménage (Q5 = Non) mais son sort (Q7 : volée, vendue, donnée, jetée…) n'est pas renseigné. L'attrition ne peut pas être classée.",
                        "Renseigner le sort de la moustiquaire (Q7).",
                        $c('net_absence_reason', 'vide'));
                } elseif ($reason !== '7' && $blank('net_not_kept_reason')) {
                    $results[] = $this->q('Q-FUA-65', 'warning', self::FU_QUERY_CODES['Q-FUA-65'][1],
                        "Ménage {$id}, Form 7 ({$label}) : la moustiquaire n'est plus dans le ménage (Q7 = {$reason}) mais la question Q8.2 « Pourquoi n'avez-vous pas gardé cette moustiquaire ? » n'est pas renseignée.",
                        "Saisir la raison donnée par le répondant (Q8.2).",
                        $c('net_not_kept_reason', 'vide'));
                }
                if ($reason === '99' && $blank('net_absence_reason_other')) {
                    $otherMissing('Q7 (sort de la moustiquaire)', 'net_absence_reason_other', 'Autre');
                }
                if (in_array($reason, ['7', '10'], true)) {
                    $uses = self::fuChecked($r, 'net_material_use');
                    if (empty($uses)) {
                        $results[] = $this->q('Q-FUA-38', 'warning', self::FU_QUERY_CODES['Q-FUA-38'][1],
                            "Ménage {$id}, Form 7 ({$label}) : la moustiquaire est déclarée utilisée à d'autres usages (Q7 = {$reason}) mais l'usage du matériau (Q8) n'est pas coché.",
                            "Cocher le ou les usages du matériau (Q8).",
                            $c('net_material_use', "Q7 = {$reason}, Q8 vide"));
                    } elseif (in_array('96', $uses, true) && $blank('net_material_use_other')) {
                        $otherMissing('Q8 (usage du matériau)', 'net_material_use_other', 'Autre');
                    }
                }
                // Questions affichées seulement si la moustiquaire est présente (Q5 = Oui)
                $hidden = [
                    'net_location'        => ['Q9 emplacement', ['1' => 'suspendue', '2' => 'suspendue repliée', '3' => 'non suspendue', '4' => 'rangée', '5' => 'rangée emballée', '6' => 'indisponible']],
                    'net_used_last_night' => ['Q12 utilisée la nuit dernière', ['1' => 'Oui', '0' => 'Non', '98' => 'Ne sait pas']],
                    'itn_utilisation_7j'  => ['Q15 nuits d\'utilisation', ['1' => '7 nuits', '2' => '5-6 nuits', '3' => '1-4 nuits', '4' => 'non utilisée la semaine', '5' => 'jamais utilisée', '98' => 'Ne sait pas']],
                    'itn_ever_washed'     => ['Q16 déjà lavée', ['1' => 'Oui', '0' => 'Non', '98' => 'Ne sait pas']],
                    'itn_has_holes'       => ['Q21 trous', ['1' => 'Oui', '0' => 'Non', '98' => 'Ne sait pas']],
                ];
                $found = collect($hidden)->filter(fn($d, $f) => ($r[$f] ?? '') !== '')
                    ->map(fn($d, $f) => "{$d[0]} = " . ($d[1][$r[$f]] ?? $r[$f]));
                if ($found->isNotEmpty()) {
                    $results[] = $this->q('Q-FUA-26', 'warning', self::FU_QUERY_CODES['Q-FUA-26'][1],
                        "Ménage {$id}, Form 7 ({$label}) : sur cette fiche, la moustiquaire est déclarée absente (Q5 net_present = Non) mais des réponses réservées aux moustiquaires présentes sont enregistrées : "
                        . $found->implode(', ') . '.' . $dupInfo($code, (string) $inst),
                        "Ouvrir la fiche n°{$inst} : si la moustiquaire était présente, corriger Q5 à Oui ; sinon effacer les réponses masquées.",
                        $c('net_present / ' . $found->keys()->implode(' / '), 'net_present=0 ; ' . $found->implode(' ; ')));
                }
                continue;
            }

            $seen = (string) ($r['fu_bednet_seen'] ?? '');
            if ($seen === '') {
                $results[] = $this->q('Q-FUA-66', 'info', self::FU_QUERY_CODES['Q-FUA-66'][1],
                    "Ménage {$id}, Form 7 ({$label}) : la moustiquaire est présente mais la question Q5.1 « Est-ce que le ménage vous a laissé voir la moustiquaire ? » n'est pas renseignée (fiche probablement saisie avant l'ajout de cette question). L'observation des trous dépend de cette réponse.",
                    "Compléter Q5.1 si l'information est connue.",
                    $c('fu_bednet_seen', 'vide'));
            }
            if ($used === '1' && in_array($use7, self::FU_NOT_USED_WEEK, true)) {
                $results[] = $this->q('Q-FUA-27', 'critical', self::FU_QUERY_CODES['Q-FUA-27'][1],
                    "Ménage {$id}, Form 7 ({$label}) : quelqu'un a dormi sous la moustiquaire la nuit dernière (Q12 = Oui) mais elle est déclarée non utilisée la semaine dernière (Q15 = {$use7}).",
                    "Corriger Q12 ou Q15.",
                    $c('net_used_last_night / itn_utilisation_7j', "1 / {$use7}"));
            }
            if ($use7 === '1' && $used === '0') {
                $results[] = $this->q('Q-FUA-28', 'warning', self::FU_QUERY_CODES['Q-FUA-28'][1],
                    "Ménage {$id}, Form 7 ({$label}) : la moustiquaire est déclarée utilisée chaque nuit (Q15 = 7 nuits) mais personne n'a dormi dessous la nuit dernière (Q12 = Non).",
                    "Vérifier les deux réponses avec l'agent.",
                    $c('net_used_last_night / itn_utilisation_7j', '0 / 1'));
            }
            if ($used === '1' && in_array($r['net_location'] ?? '', ['4', '5'], true)) {
                $results[] = $this->q('Q-FUA-29', 'warning', self::FU_QUERY_CODES['Q-FUA-29'][1],
                    "Ménage {$id}, Form 7 ({$label}) : la moustiquaire a été trouvée rangée (Q9 = {$r['net_location']}) alors que quelqu'un aurait dormi dessous la nuit dernière.",
                    "Vérifier l'emplacement observé et l'utilisation déclarée.",
                    $c('net_location / net_used_last_night', "{$r['net_location']} / 1"));
            }
            if ($used === '1') {
                $nPers = (int) ($r['fu_num_pers_net'] ?? 0);
                if ($nPers <= 0) {
                    $results[] = $this->q('Q-FUA-30', 'warning', self::FU_QUERY_CODES['Q-FUA-30'][1],
                        "Ménage {$id}, Form 7 ({$label}) : quelqu'un a dormi sous la moustiquaire la nuit dernière mais le nombre de personnes (Q14) est vide ou nul.",
                        "Renseigner le nombre de personnes et leur numéro dans le ménage.",
                        $c('fu_num_pers_net', ($r['fu_num_pers_net'] ?? '') ?: 'vide'));
                } else {
                    $persons = [];
                    for ($i = 1; $i <= min($nPers, 5); $i++) {
                        $p = $r["fu_hh_pers{$i}_num"] ?? '';
                        if ($p !== '') $persons[] = $p;
                    }
                    // « 00 » (personne hors liste des membres) peut apparaître plusieurs fois
                    $numbered = array_values(array_filter($persons, fn($p) => (int) $p > 0));
                    if (($r['bed_net_duplicate_check'] ?? '') === '1' || count($numbered) !== count(array_unique($numbered))) {
                        $results[] = $this->q('Q-FUA-31', 'warning', self::FU_QUERY_CODES['Q-FUA-31'][1],
                            "Ménage {$id}, Form 7 ({$label}) : la même personne est sélectionnée plusieurs fois parmi les dormeurs (" . implode(', ', $persons) . ").",
                            "Corriger les numéros des personnes ayant dormi sous la moustiquaire.",
                            $c('fu_hh_pers1_num … fu_hh_pers5_num', implode(', ', $persons)));
                    }
                    // Identifiant saisi (bed_net_persN) ≠ numéro sélectionné (fu_hh_persN_num)
                    $idMismatch = [];
                    for ($i = 1; $i <= min($nPers, 5); $i++) {
                        $sel = (string) ($r["fu_hh_pers{$i}_num"] ?? '');
                        $ent = trim((string) ($r["bed_net_pers{$i}"] ?? ''));
                        if ($sel === '' || $ent === '' || !preg_match('/(\d+)\s*$/', $ent, $mm)) continue;
                        if ((int) $mm[1] !== (int) $sel) $idMismatch[] = "personne {$i} : n° {$sel} sélectionné, {$ent} saisi";
                    }
                    if ($idMismatch) {
                        $results[] = $this->q('Q-FUA-63', 'warning', self::FU_QUERY_CODES['Q-FUA-63'][1],
                            "Ménage {$id}, Form 7 ({$label}) : l'identifiant recopié du dormeur ne correspond pas au numéro sélectionné (" . implode(' ; ', $idMismatch) . ").",
                            "Recopier l'identifiant affiché ([ménage]-[n° personne]) ou corriger le numéro sélectionné.",
                            $c('fu_hh_persN_num / bed_net_persN', implode(' ; ', $idMismatch)));
                    }
                    $tooHigh = $maxMember > 0 ? array_filter($persons, fn($p) => (int) $p > $maxMember) : [];
                    if ($tooHigh) {
                        $results[] = $this->q('Q-FUA-32', 'warning', self::FU_QUERY_CODES['Q-FUA-32'][1],
                            "Ménage {$id}, Form 7 ({$label}) : numéro(s) de personne " . implode(', ', $tooHigh) . " supérieur(s) au nombre de membres du ménage ({$maxMember}).",
                            "Vérifier le numéro de la personne dans la liste des membres, ou ajouter le membre manquant.",
                            $c('fu_hh_persN_num', implode(', ', $tooHigh) . " (max {$maxMember})"));
                    }
                }
            }
            $loc = (string) ($r['net_location'] ?? '');

            // Q6 : ancienneté déclarée vs temps écoulé depuis la distribution (baseline)
            $dur = trim((string) ($r['net_duration_months'] ?? ''));
            if ($dur !== '' && $dur !== '98' && is_numeric($dur) && $baseDate !== '' && ($r['afw_date'] ?? '') !== '') {
                try {
                    $elapsed = (int) round(\Carbon\Carbon::parse($baseDate)->floatDiffInMonths(\Carbon\Carbon::parse($r['afw_date'])));
                    if (abs((int) $dur - $elapsed) > 2) {
                        $results[] = $this->q('Q-FUA-36', 'warning', self::FU_QUERY_CODES['Q-FUA-36'][1],
                            "Ménage {$id}, Form 7 ({$label}) : ancienneté déclarée de {$dur} mois (Q6) alors que la moustiquaire a été distribuée il y a environ {$elapsed} mois (baseline du {$baseDate}, suivi du {$r['afw_date']}).",
                            "Vérifier Q6 (98 si le répondant ne sait pas) ; une moustiquaire de l'étude a l'âge de la distribution.",
                            $c('net_duration_months', "{$dur} mois (attendu ≈ {$elapsed})"));
                    }
                } catch (\Throwable) {}
            }

            // Q9 / Q10 : raison de non-suspension
            $nh = (string) ($r['net_not_hanging_reason'] ?? '');
            if (in_array($loc, ['3', '4', '5'], true) && $nh === '') {
                $results[] = $this->q('Q-FUA-39', 'warning', self::FU_QUERY_CODES['Q-FUA-39'][1],
                    "Ménage {$id}, Form 7 ({$label}) : la moustiquaire n'est pas suspendue (Q9 = {$loc}) mais la raison (Q10) n'est pas renseignée.",
                    "Renseigner la raison pour laquelle la moustiquaire n'est pas suspendue.",
                    $c('net_location / net_not_hanging_reason', "{$loc} / vide"));
            } elseif (in_array($loc, ['1', '2'], true) && $nh !== '') {
                $results[] = $this->q('Q-FUA-39', 'warning', self::FU_QUERY_CODES['Q-FUA-39'][1],
                    "Ménage {$id}, Form 7 ({$label}) : la moustiquaire est suspendue (Q9 = {$loc}) mais une raison de non-suspension est enregistrée (Q10 = {$nh}, valeur restée après changement de réponse).",
                    "Vérifier l'emplacement observé ; effacer Q10 si la moustiquaire est bien suspendue.",
                    $c('net_location / net_not_hanging_reason', "{$loc} / {$nh}"));
            }
            if ($nh === '96' && $blank('net_not_hanging_reason_oth')) {
                $otherMissing('Q10 (raison de non-suspension)', 'net_not_hanging_reason_oth', 'Autre');
            }
            if (($r['net_sleeping_place_type'] ?? '') === '99' && $blank('net_sleeping_place_oth')) {
                $otherMissing('Q11 (type de couchage)', 'net_sleeping_place_oth', 'Autre');
            }

            // Q11 : couchage « Jamais utilisée » vs utilisation déclarée
            if (($r['net_sleeping_place_type'] ?? '') === '7' && ($used === '1' || in_array($use7, ['1', '2', '3'], true))) {
                $results[] = $this->q('Q-FUA-60', 'warning', self::FU_QUERY_CODES['Q-FUA-60'][1],
                    "Ménage {$id}, Form 7 ({$label}) : le type de couchage est « Jamais utilisée » (Q11 = 7) alors que la moustiquaire est déclarée utilisée (Q12 = {$used}, Q15 = {$use7}).",
                    "Corriger le type de couchage ou les réponses sur l'utilisation.",
                    $c('net_sleeping_place_type / net_used_last_night / itn_utilisation_7j', "7 / {$used} / {$use7}"));
            }

            // Q13 : raison de non-utilisation
            $nr = (string) ($r['no_used_last_night_rson'] ?? '');
            if ($used === '0' && $nr === '96' && $blank('no_use_lst_nght_roth')) {
                $otherMissing('Q13 (raison de non-utilisation)', 'no_use_lst_nght_roth', 'Autre');
            }
            if ($used === '0' && $nr === '8' && in_array($loc, ['1', '2'], true)) {
                $results[] = $this->q('Q-FUA-61', 'warning', self::FU_QUERY_CODES['Q-FUA-61'][1],
                    "Ménage {$id}, Form 7 ({$label}) : personne n'a dormi dessous car elle n'était « pas disponible la nuit dernière (lavage…) » (Q13 = 8), mais elle a été trouvée suspendue au-dessus du couchage (Q9 = {$loc}).",
                    "Vérifier avec l'agent : moustiquaire réinstallée depuis, ou raison / emplacement à corriger.",
                    $c('no_used_last_night_rson / net_location', "8 / {$loc}"));
            }

            // Q17 : nombre de lavages
            $wc = trim((string) ($r['itn_wash_count_6m'] ?? ''));
            if (($r['itn_ever_washed'] ?? '') === '1' && $wc !== '' && $wc !== '98' && is_numeric($wc) && ((int) $wc === 0 || (int) $wc > 12)) {
                $results[] = $this->q('Q-FUA-62', 'warning', self::FU_QUERY_CODES['Q-FUA-62'][1],
                    "Ménage {$id}, Form 7 ({$label}) : " . ((int) $wc === 0
                        ? "la moustiquaire est déclarée déjà lavée (Q16 = Oui) mais 0 lavage au cours des 6 derniers mois (Q17)."
                        : "{$wc} lavages déclarés au cours des 6 derniers mois (Q17), soit plus de 2 par mois."),
                    (int) $wc === 0 ? "Vérifier Q17 : 0 est possible si le dernier lavage date de plus de 6 mois, sinon corriger." : "Vérifier le nombre de lavages avec le répondant.",
                    $c('itn_ever_washed / itn_wash_count_6m', "1 / {$wc}"));
            }

            // Q30.1 : modification « Autre »
            if (($r['itn_modification_type'] ?? '') === '4' && $blank('itn_modification_other')) {
                $otherMissing('Q30 (type de modification)', 'itn_modification_other', 'Autre');
            }

            $holeCount = array_sum(\App\Services\CohortAFollowUpService::holeCounts($r));

            // ── Moustiquaire complètement déchirée (inutilisable) ──
            // Q10 = « complètement déchirée » ⇒ Q21 (trous) = Oui, et 999 dans CHAQUE champ du comptage
            // (trous non comptables). 999 ne doit pas apparaître dans une partie seulement des champs.
            $tornCode   = $this->fuTornCode();
            $tornN      = \App\Services\CohortAFollowUpService::tornFieldCount($r);
            $nFields    = count(\App\Services\CohortAFollowUpService::holeFields());
            $q10Torn    = $tornCode !== null && $nh === $tornCode;
            $countShown = ($r['itn_has_holes'] ?? '') === '1' && $loc !== '6' && $seen !== '0';
            if ($q10Torn && ($r['itn_has_holes'] ?? '') !== '1') {
                $results[] = $this->q('Q-FUA-68', 'critical', self::FU_QUERY_CODES['Q-FUA-68'][1],
                    "Ménage {$id}, Form 7 ({$label}) : la moustiquaire n'est pas suspendue car complètement déchirée (Q10) mais Q21 « A-t-elle déjà eu des trous ? » = " . (($r['itn_has_holes'] ?? '') === '' ? 'vide' : $r['itn_has_holes']) . ". Une moustiquaire complètement déchirée a forcément des trous.",
                    "Corriger Q21 à Oui, puis saisir 999 dans chaque champ du comptage des trous.",
                    $c('net_not_hanging_reason / itn_has_holes', "{$nh} / " . (($r['itn_has_holes'] ?? '') ?: 'vide')));
            }
            if (($q10Torn && $countShown && $tornN < $nFields) || ($tornN > 0 && $tornN < $nFields)) {
                $results[] = $this->q('Q-FUA-69', 'warning', self::FU_QUERY_CODES['Q-FUA-69'][1],
                    "Ménage {$id}, Form 7 ({$label}) : " . ($q10Torn ? 'la moustiquaire est déclarée complètement déchirée (Q10)' : '999 (« complètement déchirée ») est saisi dans le comptage des trous')
                    . " mais seulement {$tornN} champ(s) sur {$nFields} du comptage valent 999. Quand la moustiquaire est complètement déchirée, chaque champ (toit et côtés 1 à 4, tailles 1 à 4) doit valoir 999.",
                    "Saisir 999 dans chacun des {$nFields} champs du comptage, ou compter les trous si la moustiquaire n'est pas complètement déchirée.",
                    $c('roof/z1…z4_itn_hole_size1…4', "{$tornN}/{$nFields} à 999"));
            }
            if ($tornN > 0 && $tornCode !== null && in_array($loc, ['3', '4', '5'], true) && !$q10Torn) {
                $results[] = $this->q('Q-FUA-70', 'warning', self::FU_QUERY_CODES['Q-FUA-70'][1],
                    "Ménage {$id}, Form 7 ({$label}) : le comptage des trous indique une moustiquaire complètement déchirée (999) mais la raison de non-suspension (Q10) est « " . ($nh === '' ? 'vide' : $nh) . " » au lieu de « Moustiquaire complètement déchirée ».",
                    "Corriger Q10, ou compter les trous si la moustiquaire n'est pas complètement déchirée.",
                    $c('net_not_hanging_reason / comptage', ($nh ?: 'vide') . ' / 999'));
            }

            // Q10 n'est posée que si la moustiquaire n'est pas suspendue : une moustiquaire complètement
            // déchirée (999) trouvée suspendue au-dessus du couchage (Q9 = 1 ou 2) est incohérente.
            if ($tornN > 0 && in_array($loc, ['1', '2'], true)) {
                $results[] = $this->q('Q-FUA-71', 'warning', self::FU_QUERY_CODES['Q-FUA-71'][1],
                    "Ménage {$id}, Form 7 ({$label}) : le comptage des trous indique une moustiquaire complètement déchirée et inutilisable (999) alors qu'elle a été trouvée suspendue au-dessus du couchage (Q9 = {$loc})"
                    . ($used === '1' ? " et que quelqu'un a dormi dessous la nuit dernière (Q12 = Oui)" : '') . ". Dans ce cas, la Q10 « complètement déchirée » ne peut pas être renseignée.",
                    "Vérifier avec l'agent : si la moustiquaire est réellement inutilisable, corriger l'emplacement (Q9) puis renseigner Q10 ; sinon compter les trous au lieu de saisir 999.",
                    $c('net_location / comptage', "{$loc} / 999"));
            }

            if ($seen === '0' && ($holeCount > 0 || $tornN > 0)) {
                $results[] = $this->q('Q-FUA-67', 'warning', self::FU_QUERY_CODES['Q-FUA-67'][1],
                    "Ménage {$id}, Form 7 ({$label}) : le ménage n'a pas laissé voir la moustiquaire (Q5.1 = Non) mais {$holeCount} trou(s) sont comptés. Le comptage des trous n'est affiché que si la moustiquaire a été vue.",
                    "Vérifier Q5.1 : si la moustiquaire a été vue, corriger à Oui ; sinon effacer le comptage des trous.",
                    $c('fu_bednet_seen / *_itn_hole_size*', "0 / {$holeCount} trou(s)"));
            }
            // Comptage des trous affiché si Q21 = Oui, Q9 ≠ « temporairement indisponible » et Q5.1 = Oui
            // (Q5.1 vide : fiche antérieure à l'ajout de la question, contrôlée comme avant)
            // Moustiquaire complètement déchirée (999) : trous non comptés par principe, contrôles ci-dessus
            if (($r['itn_has_holes'] ?? '') === '1' && ($r['net_location'] ?? '') !== '6' && $seen !== '0' && $tornN === 0) {
                $total = $holeCount;
                $repaired = (int) ($r['itn_hole_repaired_full'] ?? 0) + (int) ($r['itn_hole_repaired_partial'] ?? 0);
                if ($total === 0 && $repaired === 0) {
                    $results[] = $this->q('Q-FUA-33', 'warning', self::FU_QUERY_CODES['Q-FUA-33'][1],
                        "Ménage {$id}, Form 7 ({$label}) : la moustiquaire a des trous (Q21 = Oui) mais aucun trou n'est compté (tailles 1 à 4 = 0 ou vides dans toutes les zones : toit, côtés 1 à 4). Le pHI ne peut pas être calculé.",
                        "Compter les trous par taille, ou corriger Q21 si la moustiquaire n'a pas de trou.",
                        $c('roof/z1…z4_itn_hole_size1…4', '0'));
                } elseif ($total > 0 && (int) ($r['itn_hole_repaired_full'] ?? 0) > $total) {
                    $results[] = $this->q('Q-FUA-34', 'warning', self::FU_QUERY_CODES['Q-FUA-34'][1],
                        "Ménage {$id}, Form 7 ({$label}) : {$r['itn_hole_repaired_full']} trou(s) complètement réparé(s) pour {$total} trou(s) compté(s).",
                        "Vérifier le comptage des trous et des réparations.",
                        $c('itn_hole_repaired_full / trous comptés', "{$r['itn_hole_repaired_full']} / {$total}"));
                }
            }
        }

        if (!empty($nets) && $f7->count() > count($nets)) {
            $results[] = $this->q('Q-FUA-35', 'warning', self::FU_QUERY_CODES['Q-FUA-35'][1],
                "Ménage {$id} : {$f7->count()} Form 7 saisis pour " . count($nets) . " moustiquaire(s) de l'étude distribuée(s) à la baseline.",
                "Rechercher les fiches en double ou saisies pour une autre moustiquaire.",
                $ctx(self::FU_F7, ['field' => 'form_7 (nombre)', 'value' => "Saisi : {$f7->count()}  |  Distribué : " . count($nets)]));
        }
        return $results;
    }

    // ══════════════════════════════════════════════════════════════════════════
    // COHORTE B — Form 10 (les suivis sont traités dans l'ordre chronologique)
    // ══════════════════════════════════════════════════════════════════════════

    /** Code de la moustiquaire de l'étude (saisie manuelle ; scan des anciennes versions) */
    private static function fuB10Code(array $r): string
    {
        return self::fuNorm(($r['itn_unique_id_saisi'] ?? '') ?: ($r['itn_unique_id_scan'] ?? ''));
    }

    /** Code de la moustiquaire de remplacement (fb_code_bednet_replaced ; champs des anciennes versions) */
    private static function fuB10Repl(array $r): string
    {
        return self::fuNorm(($r['fb_code_bednet_replaced'] ?? '')
            ?: (($r['itn_unique_id_scan_2'] ?? '') ?: ($r['itn_unique_id_saisi_2'] ?? '')));
    }

    /** @param array $rawByEvent [event => raw rows] */
    private function checkCohortBFollowUp(array $rawByEvent, Collection $visits, array $baseNets): array
    {
        $results     = [];
        $withdrawn   = [];   // code => libellé du suivi où il a été retiré
        $hhExtra     = [];   // household_id => [codes de remplacement reçus aux suivis précédents]
        $allBaseline = [];
        foreach ($baseNets as $id => $nets) foreach ($nets as $c) if ($c !== '') $allBaseline[$c] = $id;
        $replUsed = [];      // code de remplacement => [household_id, libellé]

        foreach (RedCapService::COHORT_B_EVENTS as $event) {
            $expected = self::FU_B_EVENT_CODE[$event];
            $evLabel  = self::fuEventLabel($event);
            $raw      = $rawByEvent[$event] ?? [];
            $f10ByHh  = $this->form10Rows($raw)->groupBy('household_id');
            // Form 10a (non répétable) : une ligne par ménage
            $f10aByHh = collect($raw)->filter(fn($r) => ($r['household_id'] ?? '') !== ''
                && ($r['redcap_repeat_instrument'] ?? '') === ''
                && self::fuFilled($r, ['fub_date', 'fub_done', 'fub_initials']))->keyBy('household_id');
            $newWithdrawn = [];
            $newRepl      = [];

            foreach ($f10ByHh->keys()->merge($f10aByHh->keys())->unique() as $id) {
                $f10 = $f10ByHh->get($id, collect());
                $a   = $f10aByHh->get($id, []);
                $hh  = $this->visitOf($visits, $id) ?? [];
                $baseCtx = fn(array $r, array $extra) => array_merge([
                    'event'        => $event,
                    'form'         => self::FU_F10,
                    'instance'     => $r['redcap_repeat_instance'] ?? '',
                    'household_id' => $id,
                    'tablet'       => ($a['fub_user'] ?? '') ?: ($hh['a_tablette_id'] ?? ''),
                    'initials'     => strtoupper(($r['fw_cb_initials'] ?? '') ?: (($a['fub_initials'] ?? '') ?: ($hh['a_initiales_id'] ?? ''))),
                ], $extra);
                $aCtx = fn(array $extra) => $baseCtx($a, array_merge(['form' => self::FU_F10A, 'instance' => ''], $extra));

                if (($hh['consent_accepted'] ?? '') !== '1' || ($hh['study_cohort'] ?? '') !== '2') {
                    $cohort = match ($hh['study_cohort'] ?? '') { '1' => 'Cohorte A', '2' => 'Cohorte B (non consenti)', default => 'inconnu à la baseline' };
                    $results[] = $this->q('Q-FUB-01', 'warning', self::FU_QUERY_CODES['Q-FUB-01'][1],
                        "Au {$evLabel}, des formulaires de la Cohorte B (Form 10a : " . (empty($a) ? 'non' : 'oui') . ", Form 10 : {$f10->count()}) sont saisis pour le ménage {$id}, qui n'est pas un ménage consenti de la Cohorte B ({$cohort}).",
                        "Vérifier l'identifiant du ménage. Pour un ménage Cohorte A, utiliser le Formulaire Avant Suivi et les Form 7 et 9.",
                        $f10->isNotEmpty() ? $baseCtx($f10->first(), ['field' => 'study_cohort (baseline)', 'value' => $cohort])
                                           : $aCtx(['field' => 'study_cohort (baseline)', 'value' => $cohort]));
                    continue;
                }
                $baseDate = $hh['a_date_visite_id'] ?? '';

                // ── Form 10a : Avant retrait ──
                $done = (string) ($a['fub_done'] ?? '');
                if (empty($a)) {
                    $results[] = $this->q('Q-FUB-22', 'warning', self::FU_QUERY_CODES['Q-FUB-22'][1],
                        "Ménage {$id} : {$f10->count()} Form 10 saisi(s) au {$evLabel} mais le Formulaire Avant retrait (Form 10a : date, agent, « Êtes-vous en mesure de faire des retraits ? ») n'est pas rempli. Les fiches saisies avant l'ajout du Form 10a sont concernées.",
                        "Remplir le Form 10a du ménage pour ce suivi.",
                        $aCtx(['field' => 'fub_done', 'value' => 'Form 10a absent']));
                } else {
                    if ($issue = self::fuDateIssue($a['fub_date'] ?? '', $baseDate)) {
                        $results[] = $this->q('Q-FUB-26', 'critical', self::FU_QUERY_CODES['Q-FUB-26'][1],
                            "Ménage {$id}, Form 10a ({$evLabel}) : {$issue}.",
                            "Corriger la date de visite du suivi (fub_date).",
                            $aCtx(['field' => 'fub_date', 'value' => ($a['fub_date'] ?? '') ?: 'vide']));
                    }
                    $reason = (string) ($a['fub_notdone_reason'] ?? '');
                    if ($done === '0' && $reason === '') {
                        $results[] = $this->q('Q-FUB-23', 'critical', self::FU_QUERY_CODES['Q-FUB-23'][1],
                            "Ménage {$id}, Form 10a : le retrait des moustiquaires n'a pas pu être fait (Q03 = Non) mais la raison (Q04 : absent, refus, déménagé, autre) n'est pas renseignée.",
                            "Renseigner la raison (Q04).",
                            $aCtx(['field' => 'fub_notdone_reason', 'value' => 'vide']));
                    } elseif ($done === '0' && $reason === '99' && trim((string) ($a['fub_notdone_reason_oth'] ?? '')) === '') {
                        $results[] = $this->q('Q-FUB-19', 'warning', self::FU_QUERY_CODES['Q-FUB-19'][1],
                            "Ménage {$id}, Form 10a : raison « Autre » (Q04 = 99) sans précision (Q005, fub_notdone_reason_oth).",
                            "Saisir la raison précise.",
                            $aCtx(['field' => 'fub_notdone_reason_oth', 'value' => 'vide']));
                    }
                    if ($done === '0' && $f10->isNotEmpty()) {
                        $results[] = $this->q('Q-FUB-24', 'warning', self::FU_QUERY_CODES['Q-FUB-24'][1],
                            "Ménage {$id} : le Form 10a déclare le retrait impossible (Q03 = Non) mais {$f10->count()} Form 10 sont saisis au {$evLabel}.",
                            "Si le suivi a eu lieu, corriger Q03 à Oui ; sinon supprimer les Form 10 saisis par erreur.",
                            $aCtx(['field' => 'fub_done', 'value' => "0, {$f10->count()} Form 10"]));
                    }
                    if ($done === '1' && $f10->isEmpty()) {
                        $results[] = $this->q('Q-FUB-25', 'warning', self::FU_QUERY_CODES['Q-FUB-25'][1],
                            "Ménage {$id} : le Form 10a indique que le suivi est possible (Q03 = Oui) mais aucun Form 10 n'est saisi au {$evLabel}.",
                            "Saisir un Form 10 pour chaque moustiquaire de l'étude du ménage.",
                            $aCtx(['field' => 'fub_done / form_10', 'value' => '1 / 0 fiche']));
                    }
                }
                if ($f10->isEmpty()) continue;

                // ── Form 10 : une fiche par moustiquaire ──
                $valid = array_values(array_filter(array_merge($baseNets[$id] ?? [], $hhExtra[$id] ?? [])));
                $seenCodes = [];

                foreach ($f10 as $r) {
                    $code  = self::fuB10Code($r);
                    $repl  = self::fuB10Repl($r);
                    $inst  = $r['redcap_repeat_instance'] ?? '';
                    $label = $code !== '' ? $code : ('#' . ($inst ?: '1'));
                    $c     = fn(string $field, string $value) => $baseCtx($r, [
                        'field' => $field, 'value' => $value,
                        'extra' => "ID filet : {$label} | Remplacement : " . ($repl ?: '—') . ' | Date : ' . (($r['fw_cb_date_visit'] ?? '') ?: '—'),
                    ]);
                    $blank    = fn(string $f) => trim((string) ($r[$f] ?? '')) === '';
                    $verified = (string) ($r['itn_study_verified'] ?? '');
                    $seenQ    = (string) ($r['fub_bednet_seen'] ?? '');
                    $withQ    = (string) ($r['fub_bednet_withdrawn'] ?? '');
                    // Fiches antérieures à l'ajout de Q00 / retrait : déduites des réponses saisies
                    $seen = $seenQ !== '' ? $seenQ : (($verified !== '' || $repl !== '') ? '1' : '');
                    $with = $withQ !== '' ? $withQ : ($repl !== '' ? '1' : '');

                    if (($r['cb_followup_event'] ?? '') !== '' && $r['cb_followup_event'] !== $expected) {
                        $results[] = $this->q('Q-FUB-02', 'critical', self::FU_QUERY_CODES['Q-FUB-02'][1],
                            "Ménage {$id}, Form 10 ({$label}) : le moment du suivi déclaré (cb_followup_event = {$r['cb_followup_event']}) ne correspond pas à l'événement REDCap {$evLabel} (code attendu {$expected}).",
                            "Corriger le moment du suivi ou déplacer la fiche vers le bon événement.",
                            $c('cb_followup_event', "{$r['cb_followup_event']} (attendu {$expected})"));
                    }
                    if ($issue = self::fuDateIssue($r['fw_cb_date_visit'] ?? '', $baseDate)) {
                        $results[] = $this->q('Q-FUB-03', 'critical', self::FU_QUERY_CODES['Q-FUB-03'][1],
                            "Ménage {$id}, Form 10 ({$label}) : {$issue}.",
                            "Corriger la date de visite du suivi (fw_cb_date_visit).",
                            $c('fw_cb_date_visit', ($r['fw_cb_date_visit'] ?? '') ?: 'vide'));
                    }
                    if ($code === '') {
                        $results[] = $this->q('Q-FUB-04', 'critical', self::FU_QUERY_CODES['Q-FUB-04'][1],
                            "Ménage {$id}, Form 10 #{$inst} : le code de la moustiquaire (itn_unique_id_saisi) n'est pas saisi.",
                            "Saisir le code de la moustiquaire (sélectionner son numéro pour pré-remplir le code).",
                            $c('itn_unique_id_saisi', 'vide'));
                    } else {
                        if (isset($withdrawn[$code])) {
                            $results[] = $this->q('Q-FUB-07', 'critical', self::FU_QUERY_CODES['Q-FUB-07'][1],
                                "Ménage {$id}, Form 10 : la moustiquaire {$code} a déjà été retirée au {$withdrawn[$code]}. Une moustiquaire retirée ne peut pas l'être à nouveau.",
                                "Vérifier le code ; au suivi précédent, la moustiquaire a été remplacée (code « … R »).",
                                $c('itn_unique_id_saisi', $code));
                        } elseif (!empty($valid) && !in_array($code, $valid, true)) {
                            $results[] = $this->q('Q-FUB-05', 'critical', self::FU_QUERY_CODES['Q-FUB-05'][1],
                                "Ménage {$id}, Form 10 : le code {$code} ne correspond à aucune moustiquaire du ménage (distribuées à la baseline ou reçues en remplacement : " . implode(', ', $valid) . ").",
                                "Vérifier le code (erreur de saisie probable) ou l'identifiant du ménage.",
                                $c('itn_unique_id_saisi', $code));
                        }
                        if (isset($seenCodes[$code])) {
                            $results[] = $this->q('Q-FUB-06', 'critical', self::FU_QUERY_CODES['Q-FUB-06'][1],
                                "Ménage {$id} : la moustiquaire {$code} est saisie dans plusieurs Form 10 au {$evLabel}.",
                                "Supprimer la fiche en double ou corriger le code.",
                                $c('itn_unique_id_saisi', $code));
                        }
                        $seenCodes[$code] = true;
                    }

                    // Q00 « Avez-vous vu cette moustiquaire ? »
                    if ($seenQ === '') {
                        $results[] = $this->q('Q-FUB-16', 'info', self::FU_QUERY_CODES['Q-FUB-16'][1],
                            "Ménage {$id}, Form 10 ({$label}) : la question Q00 « Avez-vous vu cette moustiquaire ? » n'est pas renseignée"
                            . ($seen === '1' ? " (fiche saisie avant l'ajout de la question ; la moustiquaire est considérée vue car la suite est remplie)." : '. Toute la suite de la fiche en dépend.'),
                            "Renseigner Q00.",
                            $c('fub_bednet_seen', 'vide'));
                    }
                    if ($seen === '0') {
                        $dest = (string) ($r['fub_bednet_dest'] ?? '');
                        if ($dest === '') {
                            $results[] = $this->q('Q-FUB-18', 'critical', self::FU_QUERY_CODES['Q-FUB-18'][1],
                                "Ménage {$id}, Form 10 ({$label}) : la moustiquaire n'a pas été vue (Q00 = Non) mais son sort (volée, vendue, donnée, jetée, cachée…) n'est pas renseigné.",
                                "Renseigner le sort de la moustiquaire.",
                                $c('fub_bednet_dest', 'vide'));
                        } elseif ($dest === '99' && $blank('fub_bednet_dest_oth')) {
                            $results[] = $this->q('Q-FUB-19', 'warning', self::FU_QUERY_CODES['Q-FUB-19'][1],
                                "Ménage {$id}, Form 10 ({$label}) : sort de la moustiquaire « Autre » sans précision (Q7.1, fub_bednet_dest_oth).",
                                "Saisir la précision.",
                                $c('fub_bednet_dest_oth', 'vide'));
                        }
                        if (in_array($dest, ['7', '10'], true) && empty(self::fuChecked($r, 'fub_bednet_usage'))) {
                            $results[] = $this->q('Q-FUB-20', 'warning', self::FU_QUERY_CODES['Q-FUB-20'][1],
                                "Ménage {$id}, Form 10 ({$label}) : la moustiquaire est utilisée à d'autres usages (sort = {$dest}) mais l'usage du matériau (Q8) n'est pas coché.",
                                "Cocher le ou les usages du matériau (Q8).",
                                $c('fub_bednet_usage', "sort = {$dest}, Q8 vide"));
                        }
                        if ($verified !== '' || $withQ !== '' || self::fuFilled($r, ['itn_found_location', 'itn_used_last_night', 'itn_use_lastweek', 'fwb_itn_ever_washed', 'fb_code_bednet_replaced'])) {
                            $results[] = $this->q('Q-FUB-12', 'warning', self::FU_QUERY_CODES['Q-FUB-12'][1],
                                "Ménage {$id}, Form 10 ({$label}) : la moustiquaire n'a pas été vue (Q00 = Non) mais des réponses sur sa vérification, son utilisation, son retrait ou un code de remplacement sont enregistrées (valeurs restées après changement de réponse).",
                                "Vérifier Q00 : si la moustiquaire a été vue, corriger à Oui ; sinon effacer les réponses masquées.",
                                $c('fub_bednet_seen / itn_study_verified / fub_bednet_withdrawn / fb_code_bednet_replaced', '0, réponses présentes'));
                        }
                        continue;
                    }
                    if ($seen !== '1') continue;

                    // ── Moustiquaire vue ──
                    if ($verified === '') {
                        $results[] = $this->q('Q-FUB-08', 'critical', self::FU_QUERY_CODES['Q-FUB-08'][1],
                            "Ménage {$id}, Form 10 ({$label}) : la moustiquaire a été vue mais la question Q01 « Cette moustiquaire a-t-elle été reçue dans le cadre de l'étude ? » (itn_study_verified) n'est pas renseignée.",
                            "Renseigner itn_study_verified puis compléter la fiche.",
                            $c('itn_study_verified', 'vide'));
                    } elseif ($verified === '0' && self::fuFilled($r, ['itn_found_location', 'itn_used_last_night', 'itn_use_lastweek', 'fwb_itn_ever_washed', 'itn_main_user'])) {
                        $results[] = $this->q('Q-FUB-12', 'warning', self::FU_QUERY_CODES['Q-FUB-12'][1],
                            "Ménage {$id}, Form 10 ({$label}) : la moustiquaire n'est pas vérifiée comme moustiquaire de l'étude (Q01 = Non) mais des réponses sur son emplacement, son utilisation ou son lavage sont enregistrées.",
                            "Vérifier Q01 : si la moustiquaire est bien de l'étude, corriger à Oui ; sinon effacer les réponses masquées.",
                            $c('itn_study_verified / itn_used_last_night', 'itn_study_verified=0, réponses présentes'));
                    } elseif ($verified === '1') {
                        $used = $r['itn_used_last_night'] ?? '';
                        $use7 = $r['itn_use_lastweek'] ?? '';
                        if ($used === '1' && in_array($use7, self::FU_NOT_USED_WEEK, true)) {
                            $results[] = $this->q('Q-FUB-13', 'critical', self::FU_QUERY_CODES['Q-FUB-13'][1],
                                "Ménage {$id}, Form 10 ({$label}) : quelqu'un a dormi sous la moustiquaire la nuit dernière (Q04 = Oui) mais elle est déclarée non utilisée la semaine dernière (Q06 = {$use7}).",
                                "Corriger Q04 ou Q06.",
                                $c('itn_used_last_night / itn_use_lastweek', "1 / {$use7}"));
                        }
                        if ($use7 === '1' && $used === '0') {
                            $results[] = $this->q('Q-FUB-14', 'warning', self::FU_QUERY_CODES['Q-FUB-14'][1],
                                "Ménage {$id}, Form 10 ({$label}) : la moustiquaire est déclarée utilisée chaque nuit (Q06) mais personne n'a dormi dessous la nuit dernière (Q04 = Non).",
                                "Vérifier les deux réponses avec l'agent.",
                                $c('itn_used_last_night / itn_use_lastweek', '0 / 1'));
                        }
                        if (($r['itn_main_user'] ?? '') === '5' && $blank('itn_main_user_other')) {
                            $results[] = $this->q('Q-FUB-19', 'warning', self::FU_QUERY_CODES['Q-FUB-19'][1],
                                "Ménage {$id}, Form 10 ({$label}) : utilisateur principal « Autre » (Q05) sans précision (Q05a).",
                                "Saisir la précision.",
                                $c('itn_main_user_other', 'vide'));
                        }
                    }

                    // Retrait (affiché dès que la moustiquaire est vue)
                    if ($withQ === '') {
                        $results[] = $this->q('Q-FUB-17', 'info', self::FU_QUERY_CODES['Q-FUB-17'][1],
                            "Ménage {$id}, Form 10 ({$label}) : la question « Avez-vous été en mesure de retirer cette moustiquaire ? » n'est pas renseignée"
                            . ($with === '1' ? " (fiche saisie avant l'ajout de la question ; un code de remplacement est saisi, la moustiquaire est considérée retirée)." : '.'),
                            "Renseigner la question du retrait.",
                            $c('fub_bednet_withdrawn', 'vide'));
                    }
                    if ($with === '0') {
                        if (($r['fub_bednet_notwith_reason'] ?? '') === '') {
                            $results[] = $this->q('Q-FUB-21', 'warning', self::FU_QUERY_CODES['Q-FUB-21'][1],
                                "Ménage {$id}, Form 10 ({$label}) : la moustiquaire n'a pas pu être retirée mais la raison n'est pas renseignée.",
                                "Renseigner la raison (refus du ménage, autre).",
                                $c('fub_bednet_notwith_reason', 'vide'));
                        }
                        continue;
                    }
                    if ($with !== '1') continue;

                    // Moustiquaire retirée → remplacée
                    if ($code !== '') $newWithdrawn[$code] = true;
                    if ($repl === '') {
                        $results[] = $this->q('Q-FUB-09', 'critical', self::FU_QUERY_CODES['Q-FUB-09'][1],
                            "Ménage {$id}, Form 10 ({$label}) : la moustiquaire est retirée mais le code de la moustiquaire de remplacement (fb_code_bednet_replaced) n'est pas saisi. La nouvelle moustiquaire ne pourra pas être suivie.",
                            "Saisir le code de la moustiquaire de remplacement remise au ménage.",
                            $c('fb_code_bednet_replaced', 'vide'));
                    } elseif ($repl === $code) {
                        $results[] = $this->q('Q-FUB-10', 'critical', self::FU_QUERY_CODES['Q-FUB-10'][1],
                            "Ménage {$id}, Form 10 : le code de remplacement ({$repl}) est identique au code de la moustiquaire retirée.",
                            "Saisir le code de la NOUVELLE moustiquaire remise au ménage.",
                            $c('fb_code_bednet_replaced', $repl));
                    } elseif (isset($allBaseline[$repl]) || isset($replUsed[$repl]) || isset($newRepl[$repl])) {
                        $where = isset($allBaseline[$repl]) ? "distribuée à la baseline au ménage {$allBaseline[$repl]}"
                            : (isset($replUsed[$repl]) ? "déjà remise en remplacement au ménage {$replUsed[$repl][0]} ({$replUsed[$repl][1]})"
                            : "déjà remise en remplacement au ménage {$newRepl[$repl]} ({$evLabel})");
                        $results[] = $this->q('Q-FUB-11', 'critical', self::FU_QUERY_CODES['Q-FUB-11'][1],
                            "Ménage {$id}, Form 10 ({$label}) : le code de remplacement {$repl} est déjà attribué (moustiquaire {$where}).",
                            "Vérifier le code de la moustiquaire de remplacement.",
                            $c('fb_code_bednet_replaced', $repl));
                    }
                    if ($repl !== '' && $repl !== $code) {
                        $newRepl[$repl] ??= $id;
                    }
                }

                $expectedNets = count($baseNets[$id] ?? []);
                if ($expectedNets > 0 && count($seenCodes) < $expectedNets) {
                    $results[] = $this->q('Q-FUB-15', 'info', self::FU_QUERY_CODES['Q-FUB-15'][1],
                        "Ménage {$id} : " . count($seenCodes) . " fiche(s) Form 10 au {$evLabel} pour {$expectedNets} moustiquaire(s) distribuée(s). Chaque moustiquaire doit avoir sa fiche, qu'elle soit vue ou non.",
                        "Compléter un Form 10 pour chaque moustiquaire restante du ménage.",
                        $baseCtx($f10->first(), ['instance' => '', 'field' => 'form_10 (nombre)', 'value' => count($seenCodes) . " / {$expectedNets}"]));
                }
            }

            // Propagation vers les suivis suivants
            foreach (array_keys($newWithdrawn) as $code) $withdrawn[$code] ??= $evLabel;
            foreach ($newRepl as $code => $id) {
                $hhExtra[$id][] = $code;
                $replUsed[$code] ??= [$id, $evLabel];
            }
        }
        return $results;
    }

    /** Lignes Form 10 : instances répétées, ou ligne non répétée quand le formulaire n'est pas répétable à l'événement */
    private function form10Rows(array $raw): Collection
    {
        $keys = ['fw_cb_date_visit', 'itn_study_verified', 'itn_unique_id_saisi', 'fub_bednet_seen', 'cb_followup_event'];
        return collect($raw)->filter(fn($r) => ($r['household_id'] ?? '') !== '' && (
            (($r['redcap_repeat_instrument'] ?? '') === self::FU_F10 && ($r['redcap_repeat_instance'] ?? '') !== '')
            || (($r['redcap_repeat_instrument'] ?? '') === '' && self::fuFilled($r, $keys))
        ))->values();
    }
}
