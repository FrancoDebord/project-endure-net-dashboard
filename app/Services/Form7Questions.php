<?php

namespace App\Services;

/**
 * Questions du Form 7 (suivi des moustiquaires de l'étude, Cohorte A) ; répartition : QuestionBreakdown.
 * Libellés et codes conformes au dictionnaire REDCap ; les conditions reprennent les branchements.
 */
class Form7Questions
{
    private const YNK = ['1' => 'Oui', '0' => 'Non', '98' => 'Ne sait pas'];

    /** @return array<string,array> définitions pour QuestionBreakdown::build() */
    public static function definitions(): array
    {
        $present = fn($r) => ($r['net_present'] ?? '') === '1';
        $absent  = fn($r) => ($r['net_present'] ?? '') === '0';
        $washed  = fn($r) => $present($r) && ($r['itn_ever_washed'] ?? '') === '1';
        $holes   = fn($r) => $present($r) && ($r['itn_has_holes'] ?? '') === '1'
            && ($r['net_location'] ?? '') !== '6' && ($r['fu_bednet_seen'] ?? '') !== '0';

        $d = QuestionBreakdown::define(...);

        return [
            'net_present' => $d('Q5', 'La moustiquaire est-elle toujours présente dans le ménage ?', 'radio',
                ['1' => 'Oui', '0' => 'Non'], 'moustiquaires évaluées', fn($r) => true, true),
            'fu_bednet_seen' => $d('Q5.1', 'Le ménage a-t-il laissé voir la moustiquaire ?', 'radio',
                ['1' => 'Oui', '0' => 'Non'], 'moustiquaires présentes', $present, true),
            'net_duration_months' => $d('Q6', 'Depuis combien de temps avez-vous cette moustiquaire ?', 'num',
                [[0, 2, 'Moins de 3 mois'], [3, 5, '3 à 5 mois'], [6, 6, '6 mois'], [7, 7, '7 mois'], [8, 11, '8 à 11 mois'],
                 [12, 17, '12 à 17 mois'], [18, 23, '18 à 23 mois'], [24, 35, '24 à 35 mois'], [36, null, '36 mois et plus']],
                'moustiquaires présentes', $present, true),
            'net_absence_reason' => $d('Q7', 'Quel a été le sort de la moustiquaire ?', 'radio',
                ['1' => 'Volée', '2' => 'Détruite accidentellement', '3' => 'Vendue', '4' => 'Donnée à des membres de la famille',
                 '5' => 'Donnée à d\'autres personnes', '6' => 'Jetée', '7' => 'Utilisée pour d\'autres usages',
                 '10' => 'Utilisée par la famille ailleurs (ferme, école…)', '99' => 'Autre', '9' => 'Ne sait pas'],
                'moustiquaires absentes', $absent, last: ['99', '9']),
            'net_material_use' => $d('Q8', 'À quoi ce matériel a-t-il été utilisé ?', 'checkbox',
                ['1' => 'Fenêtre / porte / avant-toit', '2' => 'Protection des plantes / cultures', '3' => 'Pêche', '4' => 'Séchage du poisson',
                 '5' => 'Literie / rembourrage', '6' => 'Latrines / clôture', '7' => 'Réparation d\'autres moustiquaires',
                 '8' => 'Découpée : corde / attache / divers', '96' => 'Autre', '98' => 'Ne sait pas'],
                'moustiquaires utilisées autrement ou ailleurs', fn($r) => $absent($r) && in_array($r['net_absence_reason'] ?? '', ['7', '10'], true)),
            'net_location' => $d('Q9', 'Où la moustiquaire a-t-elle été trouvée ?', 'radio',
                ['1' => 'Suspendue au-dessus du couchage', '2' => 'Suspendue, repliée ou attachée', '3' => 'Non suspendue et non rangée',
                 '4' => 'Rangée sans emballage', '5' => 'Rangée dans son emballage', '6' => 'Temporairement indisponible'],
                'moustiquaires présentes', $present, true),
            'net_not_hanging_reason' => $d('Q10', 'Pourquoi la moustiquaire n\'est-elle pas suspendue pour dormir ?', 'radio',
                ['1' => 'Trop difficile à suspendre', '2' => 'Moustiquaire trop courte', '3' => 'Pas d\'espace pour la suspendre',
                 '4' => 'Personne pour la suspendre', '5' => 'Sera suspendue plus tard', '6' => 'Suspendue uniquement la nuit',
                 '7' => 'Conservée jusqu\'à l\'usure des autres', '8' => 'Complètement déchirée (inutilisable)', '96' => 'Autre', '98' => 'Ne sait pas'],
                'moustiquaires non suspendues', fn($r) => $present($r) && in_array($r['net_location'] ?? '', ['3', '4', '5'], true)),
            'net_sleeping_place_type' => $d('Q11', 'Pour quel type de couchage a-t-elle été utilisée principalement ?', 'radio',
                ['1' => 'Lit avec cadre (complet)', '2' => 'Lit à structure simple', '3' => 'Matelas en mousse', '4' => 'Natte en paille',
                 '5' => 'Sur herbe', '6' => 'À même le sol', '7' => 'Jamais utilisée', '99' => 'Autre'],
                'moustiquaires présentes', $present),
            'net_used_last_night' => $d('Q12', 'Quelqu\'un a-t-il dormi sous cette moustiquaire la nuit dernière ?', 'radio',
                self::YNK, 'moustiquaires présentes et déjà utilisées',
                fn($r) => $present($r) && (($r['net_sleeping_place_type'] ?? '') !== '7' || ($r['net_used_last_night'] ?? '') !== ''), true),
            'no_used_last_night_rson' => $d('Q13', 'Pourquoi personne n\'a dormi sous cette moustiquaire la nuit dernière ?', 'radio',
                ['1' => 'Pas de moustiques', '2' => 'Pas de paludisme', '3' => 'Trop chaud', '4' => 'N\'aime pas l\'odeur',
                 '5' => 'Sensation d\'être enfermé', '6' => 'Trop vieille ou trop déchirée', '7' => 'Trop sale',
                 '8' => 'Non disponible (ex. lavage)', '9' => 'Utilisateur habituel absent', '10' => 'Pas nécessaire',
                 '96' => 'Autre', '98' => 'Ne sait pas'],
                'moustiquaires non utilisées la nuit dernière', fn($r) => $present($r) && ($r['net_used_last_night'] ?? '') === '0'),
            'fu_num_pers_net' => $d('Q14', 'Combien de personnes ont dormi sous cette moustiquaire la nuit dernière ?', 'num',
                [[0, 0, 'Aucune'], [1, 1, '1 personne'], [2, 2, '2 personnes'], [3, 3, '3 personnes'], [4, 4, '4 personnes'], [5, null, '5 personnes et plus']],
                'moustiquaires utilisées la nuit dernière', fn($r) => $present($r) && ($r['net_used_last_night'] ?? '') === '1', true),
            'itn_utilisation_7j' => $d('Q15', 'Combien de nuits a-t-elle été utilisée au cours des 7 derniers jours ?', 'radio',
                ['1' => 'Chaque nuit (7 nuits)', '2' => 'La plupart des nuits (5-6)', '3' => 'Quelques nuits (1-4)',
                 '4' => 'Non utilisée la semaine dernière', '5' => 'Jamais utilisée', '98' => 'Ne sait pas'],
                'moustiquaires présentes', $present, true),
            'itn_ever_washed' => $d('Q16', 'Cette moustiquaire a-t-elle déjà été lavée ?', 'radio',
                self::YNK, 'moustiquaires présentes', $present, true),
            'itn_wash_count_6m' => $d('Q17', 'Combien de fois a-t-elle été lavée au cours des 6 derniers mois ?', 'num',
                [[0, 0, 'Aucune fois'], [1, 1, '1 fois'], [2, 2, '2 fois'], [3, 3, '3 fois'], [4, 4, '4 fois'], [5, null, '5 fois et plus']],
                'moustiquaires déjà lavées', $washed, true),
            'itn_lastwash_product' => $d('Q18', 'Qu\'a-t-on utilisé en plus de l\'eau lors du dernier lavage ?', 'radio',
                ['1' => 'Savon en barre', '2' => 'Détergent (OMO, etc.)', '3' => 'Eau de javel', '4' => 'Mélange de produits', '5' => 'Rien (eau seule)'],
                'moustiquaires déjà lavées', $washed),
            'itn_lastwash_dry_location' => $d('Q19', 'Où a-t-elle été séchée après le dernier lavage ?', 'radio',
                ['1' => 'Dehors, sur le sol', '2' => 'Dehors, sur un fil', '3' => 'Dehors, sur un buisson ou une clôture',
                 '4' => 'À l\'intérieur, sur un fil', '5' => 'À l\'intérieur, sur un meuble ou au sol'],
                'moustiquaires déjà lavées', $washed),
            'itn_lastwash_dry_exposure' => $d('Q20', 'A-t-elle été séchée à l\'ombre ou au soleil ?', 'radio',
                ['1' => 'À l\'ombre', '2' => 'Au soleil'], 'moustiquaires déjà lavées', $washed, true),
            'itn_has_holes' => $d('Q21', 'Cette moustiquaire a-t-elle déjà eu des trous ?', 'radio',
                self::YNK, 'moustiquaires présentes', $present, true),
            'itn_hole_cause' => $d('Q22', 'Comment les trous sont-ils apparus ?', 'checkbox',
                ['1' => 'Déchirée par un objet', '2' => 'Tirée et déchirée', '3' => 'Brûlée par une flamme', '4' => 'Rats ou souris',
                 '5' => 'Couture ouverte', '6' => 'D\'une autre manière', '7' => 'Ne se souvient pas'],
                'moustiquaires vues avec trous', $holes),
            'phi' => $d('Q23-26', 'État physique selon l\'indice de trous (pHI)', 'calc',
                ['bon' => 'Bon (pHI ≤ 64)', 'acceptable' => 'Acceptable (65 à 642)', 'dechire' => 'Déchiré (≥ 643)'],
                'moustiquaires vues et évaluables', $present, true),
            'itn_hole_repaired_full' => $d('Q27', 'Nombre de trous complètement réparés', 'num',
                [[0, 0, 'Aucun'], [1, 1, '1 trou'], [2, 2, '2 trous'], [3, null, '3 trous et plus']], 'moustiquaires vues avec trous', $holes, true),
            'itn_hole_repaired_partial' => $d('Q28', 'Nombre de réparations partielles', 'num',
                [[0, 0, 'Aucune'], [1, 1, '1 réparation'], [2, 2, '2 réparations'], [3, null, '3 réparations et plus']], 'moustiquaires vues avec trous', $holes, true),
            'itn_modified' => $d('Q29', 'La moustiquaire a-t-elle été modifiée ?', 'radio',
                ['1' => 'Oui', '0' => 'Non', '9' => 'Ne sait pas'], 'moustiquaires vues avec trous', $holes, true),
            'itn_modification_type' => $d('Q30', 'Comment a-t-elle été modifiée ?', 'radio',
                ['1' => 'Forme modifiée', '2' => 'Ajout pour allonger', '3' => 'Ajout pour renforcer', '4' => 'Autre'],
                'moustiquaires modifiées', fn($r) => $holes($r) && ($r['itn_modified'] ?? '') === '1'),
        ];
    }
}
