<?php

namespace App\Services;

/**
 * Questions des Form 10a (ménage) et Form 10 (moustiquaire) du suivi Cohorte B ; répartition : QuestionBreakdown.
 * Libellés, codes et branchements conformes au dictionnaire REDCap.
 */
class Form10Questions
{
    private const YN  = ['1' => 'Oui', '0' => 'Non'];
    private const YNK = ['1' => 'Oui', '0' => 'Non', '9' => 'Ne sait pas'];

    /** Form 10a — une fiche par ménage */
    public static function households(): array
    {
        $d = QuestionBreakdown::define(...);
        return [
            'fub_done' => $d('Q03', 'Le retrait des moustiquaires est-il possible dans ce ménage ?', 'radio',
                self::YN, 'ménages visités', fn($r) => true, true),
            'fub_notdone_reason' => $d('Q04', 'Pourquoi le suivi ne peut-il pas être fait ?', 'radio',
                ['1' => 'Ménage absent', '2' => 'Refus du ménage', '3' => 'Ménage déménagé', '99' => 'Autre'],
                'ménages sans retrait possible', fn($r) => ($r['fub_done'] ?? '') === '0'),
        ];
    }

    /** Form 10 — une fiche par moustiquaire */
    public static function nets(): array
    {
        $d        = QuestionBreakdown::define(...);
        // Fiches antérieures à Q00 : même règle que les indicateurs du suivi
        $seen     = fn($r) => CohortBFollowUpService::isSeen($r) === true;
        $notSeen  = fn($r) => ($r['fub_bednet_seen'] ?? '') === '0';
        $verified = fn($r) => $seen($r) && ($r['itn_study_verified'] ?? '') === '1';
        $washed   = fn($r) => $verified($r) && ($r['fwb_itn_ever_washed'] ?? '') === '1';
        $checked  = 'moustiquaires de l\'étude vérifiées';

        return [
            'fub_bednet_seen' => $d('Q00', 'La moustiquaire a-t-elle été vue ?', 'radio',
                self::YN, 'fiches Form 10', fn($r) => true, true),
            'fub_bednet_dest' => $d('', 'Moustiquaire non vue : quel a été son sort ?', 'radio',
                ['1' => 'Volée', '2' => 'Détruite accidentellement', '3' => 'Vendue', '4' => 'Donnée à des membres de la famille',
                 '5' => 'Donnée à d\'autres personnes', '6' => 'Jetée', '7' => 'Utilisée pour d\'autres usages',
                 '10' => 'Utilisée par la famille ailleurs (ferme, école…)', '11' => 'Cachée par le ménage', '99' => 'Autre', '9' => 'Ne sait pas'],
                'moustiquaires non vues', $notSeen, last: ['99', '9']),
            'fub_bednet_usage' => $d('', 'À quoi la moustiquaire non vue a-t-elle été utilisée ?', 'checkbox',
                ['1' => 'Fenêtre / porte / avant-toit', '2' => 'Protection des plantes / cultures', '3' => 'Pêche', '4' => 'Séchage du poisson',
                 '5' => 'Literie / rembourrage', '6' => 'Latrines / clôture', '7' => 'Réparation d\'autres moustiquaires',
                 '8' => 'Découpée : corde / attache / divers', '96' => 'Autre', '98' => 'Ne sait pas'],
                'moustiquaires utilisées autrement ou ailleurs', fn($r) => $notSeen($r) && in_array($r['fub_bednet_dest'] ?? '', ['7', '10'], true)),
            'itn_study_verified' => $d('Q01', 'Est-ce bien une moustiquaire de l\'étude, de la bonne marque ?', 'radio',
                self::YN, 'moustiquaires vues', $seen, true),
            'itn_found_location' => $d('Q02', 'Où la moustiquaire a-t-elle été trouvée ?', 'radio',
                ['1' => 'Suspendue au-dessus du couchage', '2' => 'Suspendue, relevée ou attachée', '3' => 'Non suspendue et non rangée',
                 '4' => 'Rangée sans emballage', '5' => 'Rangée dans son emballage'], $checked, $verified, true),
            'itn_sleeping_place_type' => $d('Q03', 'Sur quel type de couchage a-t-elle été principalement utilisée ?', 'radio',
                ['1' => 'Lit avec cadre (fini)', '2' => 'Lit avec cadre (bois / bâtons)', '3' => 'Matelas en mousse', '4' => 'Natte en roseau',
                 '5' => 'Herbe', '6' => 'Sol', '7' => 'Jamais utilisée'], $checked, $verified),
            'itn_used_last_night' => $d('Q04', 'Quelqu\'un a-t-il dormi sous cette moustiquaire la nuit dernière ?', 'radio',
                self::YNK, $checked, $verified, true),
            'itn_main_user' => $d('Q05', 'Qui utilise principalement cette moustiquaire ?', 'radio',
                ['1' => 'Jeunes enfants uniquement', '2' => 'Jeune enfant avec adulte', '3' => 'Enfant plus âgé ou adolescent',
                 '4' => 'Adulte uniquement', '5' => 'Autre'], $checked, $verified, last: ['5']),
            'itn_use_lastweek' => $d('Q06', 'Combien de nuits a-t-elle été utilisée au cours des 7 derniers jours ?', 'radio',
                ['1' => 'Chaque nuit (7 nuits)', '2' => 'La plupart des nuits (5-6)', '3' => 'Quelques nuits (1-4)',
                 '4' => 'Non utilisée la semaine dernière', '5' => 'Non utilisée du tout', '9' => 'Ne sait pas'], $checked, $verified, true),
            'itn_seasonal_use' => $d('Q07', 'Comment est-elle utilisée en saison des pluies et en saison sèche ?', 'radio',
                ['1' => 'Même usage toute l\'année', '2' => 'Surtout en saison des pluies', '3' => 'Uniquement en saison des pluies',
                 '4' => 'Non utilisée du tout', '9' => 'Ne sait pas'], $checked, $verified, true),
            'fwb_itn_ever_washed' => $d('Q08', 'Cette moustiquaire a-t-elle déjà été lavée ?', 'radio',
                self::YNK, $checked, $verified, true),
            'fwb_itn_wash_count_6m' => $d('Q09', 'Combien de fois a-t-elle été lavée au cours des 6 derniers mois ?', 'num',
                [[0, 0, 'Aucune fois'], [1, 1, '1 fois'], [2, 2, '2 fois'], [3, 3, '3 fois'], [4, 4, '4 fois'], [5, null, '5 fois et plus']],
                'moustiquaires déjà lavées', $washed, true, dk: '99'),
            'fwb_itn_lastwash_product' => $d('Q10', 'Quel produit a été utilisé lors du dernier lavage ?', 'radio',
                ['1' => 'Savon en barre', '2' => 'Détergent (OMO, etc.)', '3' => 'Eau de javel', '4' => 'Mélange de produits', '5' => 'Aucun produit'],
                'moustiquaires déjà lavées', $washed),
            'fub_bednet_withdrawn' => $d('', 'La moustiquaire a-t-elle pu être retirée ?', 'radio',
                self::YN, 'moustiquaires vues', $seen, true),
            'fub_bednet_notwith_reason' => $d('', 'Pourquoi la moustiquaire n\'a-t-elle pas pu être retirée ?', 'radio',
                ['1' => 'Refus du ménage', '99' => 'Autre'], 'moustiquaires vues mais non retirées',
                fn($r) => $seen($r) && ($r['fub_bednet_withdrawn'] ?? '') === '0'),
        ];
    }
}
