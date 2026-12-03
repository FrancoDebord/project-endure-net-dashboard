<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * Analyse thématique des questions ouvertes du formulaire Kobo « Accumulation des MII ».
 *
 * Codage déductif par mots-clés : la grille ci-dessous a été construite à partir de la lecture des
 * réponses (suivi 6 mois). Une réponse peut relever de plusieurs thèmes ; les réponses sans contenu
 * (« RAS », « non », « rien ») sont comptées à part et exclues du dénominateur. Les pourcentages sont
 * calculés sur les réponses informatives. C'est une aide à la lecture : le codage manuel des
 * verbatims (export Excel) reste la référence.
 */
class AccumulationThemes
{
    /** Réponse sans contenu exploitable (texte normalisé, sans accents, en minuscules) */
    private const NON_INFORMATIVE = '/^(r\.?\s?a\.?\s?s\.?|ras|rien|non|oui|neant|aucun|aucune|n\/?a|facultatif|merci( beaucoup)?|pas vraiment|non rien|rien (a|à) (dire|signaler|ajouter)|non,? ?(plus )?rien( a (dire|ajouter|completer|signaler))?|plus rien|rien du tout|rien pour le moment|pas d.?autres? choses? a dire|je n.?ai (rien|plus rien|pas de commentaire)( a (dire|dit|ajouter))?|je n.?ai pas d.?idee.*|non c.?est deja bon|[\.\-\s]*)\.?$/u';

    /** Grille de codage : question => thèmes [clé => [libellé, regex sur texte normalisé, groupe]] */
    public const CODEBOOK = [
        'A6' => [
            'confort'     => ['Confort de la moustiquaire', '/confort/', ''],
            'taille'      => ['Taille / largeur / forme', '/taill|yaille|vaste|larg|grand(eur|e)|espace|court|longueur|dimension|rectangul|ronde/', ''],
            'efficacite'  => ['Efficacité / protection / produit', '/efficac|protege|protection|produit|impregn|chasse les moust|insecticid/', ''],
            'ancienne'    => ['On continue avec l\'ancienne tant qu\'elle est utilisable', '/ancien\w*.{0,60}(utilisable|etat|forme|abim|use|usu|dechir|troue|gat)|jusqu.?(a|au) (usu|ce qu)|apres usu|continu\w* (d.?|a |par |avec )?(utilis|l.?ancien|les ancien|avec)|utilis\w* (les |l.?|la |des )?(plus )?ancien|etat des ancien|tant qu|pas (encore )?gate|plus ancien|une?s? apres l.?autre|utilise d.?abord/', ''],
            'remplacement'=> ['Remplacer l\'ancienne quand elle est sale, trouée ou usée', '/remplac|(je |on |nous )?(la |les )?change|sale|troue/', ''],
            'anciennes_autre' => ['Anciennes réutilisées à d\'autres fins ou jetées', '/autre (fin|chose|usage)|jete?r?\b|desinstall/', ''],
            'nouvelle'    => ['Utilisation de la nouvelle en priorité', '/(utilis\w*|pren\w*|install\w*|prefer\w*|choisi\w*)\s+(la |les |une |des )?(plus )?(nouvel|recente)|nouvel\w*\s+(sont |est )?(install|utilis)|neuves? sont prefer|recu nouvellement|(install|utilis|choisi|decid)\w*\s+(\w+\s+){0,3}(les |la |le )?(plus )?(nouvel|neuv|recent|nouveau)|aime\w* les moustiquaires (nouvel|recent)|plus recente|plus neuves?|des qu.?il y a un nouveau|nouvel\w*.{0,40}resist|quand je recois une nouvel/', ''],
            'reserve'     => ['Nouvelles mises de côté pour plus tard', '/futur|plus ?tard|plutard|reserv|stock|range|garde|conserv|depos|de cote|sachet|\bsac\b|quelques? ?part|gard\w*.{0,40}(apres|remplac|rempla)|utiliser apres/', ''],
            'consigne'    => ['Consigne du relais / du projet / de l\'étude', '/relais|recommand|consigne|projet|etude|donateur|distribut/', ''],
            'besoins'     => ['Nombre de personnes / couchages à couvrir', '/personne|membre|enfant|nombre|suffis|chaque|lit|couchage/', ''],
            'hasard'      => ['Pas de critère / au hasard', '/hasard|aleatoire|sans (aucun |consider\w* (un |les )?)?crit|n.?importe|juste une|juste un\b|seulement|tombe sur la main|pas de choix|choisi[st]? juste|juste choisi|je choisis juste/', ''],
            'meme_temps'  => ['Toutes utilisées en même temps / moustiquaires identiques', '/en meme temps|a la fois|les deux|tous utilis|toutes utilis|identiques|les memes|leq memes|pas de difference|exacte?ment ce qu|exacte de moustiquaire/', ''],
            'etat'        => ['La moustiquaire en meilleur état / la plus durable', '/meilleur etat|bon etat|selon l.?etat|usu|ursu|en forme|durer|durabl|(lorsque|quand|si) .{0,40}(abim|dechir|use)/', ''],
        ],
        'A7' => [
            'utilisee'    => ['Installée / utilisée dès réception', '/install|instal|utilis|utlis|place|accroch|mis(e|es)? en (place|meme temps)|commence|change|echange/', ''],
            'reserve'     => ['Nouvelle(s) gardée(s) en réserve', '/(gard|stock|range|conserv)\w*\s+(\w+\s+){0,3}nouvel|nouvel\w*\s+(\w+\s+){0,4}(gard|stock|range|conserv)|pour (plus tard|plutard|le futur)|stocke|stoker|l.?(ai|avons|avions) (range|rang|conserv|stock|gard)|(range|rang|conserv|depos)\w* (d.?abord|parce)|on a depose/', ''],
            'anciennes'   => ['Anciennes retirées / rangées', '/ancien\w*\s+(\w+\s+){0,4}(range|gard|conserv|stock|laiss|enlev|retir)|(range|conserv|laiss|enlev|retir|remplac)\w*\s+(\w+\s+){0,4}(ancien|celles? que nous)/', ''],
            'usees'       => ['Raison : anciennes usées, déchirées ou insuffisantes', '/dechir|troue|abim|usee|gate|insuffis|pas en bon etat|n.?(avai[st]?|avions) (pas|plus|aucune)|manqu|pas d.?autres?|en ont besoin/', ''],
            'etude'       => ['Raison : participation à l\'étude / consigne', '/etude|endure|edure|projet|consigne|recommand|donateur|distributeur|relais|demande|on nous a dit/', ''],
            'protection'  => ['Raison : se protéger des moustiques / du paludisme', '/protege|piqu|palu|moustiques|efficac|impregn|c.?est bon/', ''],
            'sechage'     => ['Séchage / aération à l\'ombre avant installation', '/ombre|sech|aer(e|a)|72 ?h/', ''],
            'hors_campagne'=> ['Reçue hors campagne (CPN, vaccination, centre de santé)', '/prenat|vaccin|hopital|cpn|centre de sante|consultation/', ''],
        ],
        'B6' => [
            'futur'       => ['Utilisation future / réserve de remplacement', '/futur|plus ?tard|plutard|apres|reserve|besoin|rechange|remplac|opportun|prochain|avenir|urgence|changer|necessaire|il le faudra|dans le cas|manquer|soucier|installer autre|trouver autre/', ''],
            'suffisance'  => ['Déjà assez de moustiquaires / anciennes encore bonnes', '/ancien\w*.{0,40}(etat|forme|utilisable|bon|pas encore|ne sont pas)|assez|beaucoup|plusieurs|deja (des|de|d.?autres)|suffis|ont d.?autres|en (bon )?etat|autres? (\w+ )?(en|en cours d.?) utilisation|sur ?plus|continuer a utiliser les anciennes/', ''],
            'campagne'    => ['Incertitude sur les prochaines distributions', '/campagne|distribution|incertitude|ne (savent|sait) (pas )?(quand|s.?il)|approvision|tarde/', ''],
            'economie'    => ['Économie / éviter le gaspillage / ne pas racheter', '/gaspill|econom|perdre|payer|achet|cout|argent|preserv|inutilement/', ''],
            'qualite'     => ['Préférences / défauts perçus (taille, produit, qualité)', '/taill|court|petit|chaleur|chaud|odeur|irrit|demange|qualit|produit|efficac|brulure|effets? secondaires|aerer/', ''],
            'don'         => ['Pour donner à des proches / invités / vendre', '/donn|invit|proche|famille|vend/', ''],
            'nsp'         => ['Ne sait pas', '/ne (sais|sait|saurai[st]?|connais) |aucune idee|pas d.?idee|je ne sais/', ''],
        ],
        'B7' => [
            'av_remplacement' => ['Avantage : remplacement rapide d\'une moustiquaire usée', '/remplac|rechange|change|echang|destruction|detruit|lave|sech|(quand|lorsque|si) .{0,40}(abim|dechir|use|gat|troue|sale)/', 'Avantages'],
            'av_securite'     => ['Avantage : sécurité en l\'absence de distribution', '/campagne|distribution|urgence|securit|manqu|reserve|plus tard|plutard|futur|besoin|assurer|a tout moment|improviste|pluie|pluvieu|a venir|opportun|servir apres|serve? apres/', 'Avantages'],
            'av_membres'      => ['Avantage : couvrir tous les membres / chaque enfant', '/chaque enfant|tous les membres|toute la famille|tout le menage|tout le monde|enfants? (peuvent|peut) dormir/', 'Avantages'],
            'av_protection'   => ['Avantage : protection contre le paludisme', '/palu|protege|abri|lutter/', 'Avantages'],
            'av_don'          => ['Avantage : dépanner un invité ou un autre ménage', '/invit|donner|autres? menages?|proche/', 'Avantages'],
            'av_economie'     => ['Avantage : économie (pas d\'achat)', '/econom|payer|achet|argent/', 'Avantages'],
            'in_rongeurs'     => ['Inconvénient : rongeurs / insectes', '/\brats?\b|souris|rongeur|cafard|termite|mang/', 'Inconvénients'],
            'in_efficacite'   => ['Inconvénient : perte d\'efficacité de l\'insecticide', '/(perd|perte|perdre).{0,25}efficac|ineficac|inefficac|produit.{0,30}(perd|inefic|inefficac)/', 'Inconvénients'],
            'in_degradation'  => ['Inconvénient : détérioration pendant le stockage', '/dechir|troue|abim|gat|sale|poussi|humid|pourr|perce|degrad/', 'Inconvénients'],
            'in_ancienne'     => ['Inconvénient : dormir sous une ancienne abîmée (risque de paludisme)', '/ancien\w*.{0,50}(mauvais|degrad|abim|deterior|plus efficace)|expose\w* .{0,30}palu|on peut avoir le palu/', 'Inconvénients'],
            'aucun_inconv'    => ['Aucun inconvénient cité', '/(pas|aucun|sans)\s+(d.?|de |le moindre )?(inconv|desagr|difficult|objection)|pas de probleme|je n.?en connais pas/', 'Inconvénients'],
            'aucun_interet'   => ['Stocker n\'a pas d\'intérêt : mieux vaut utiliser', '/aucune? avantage|ne sert a rien|le mieux c.?est de l.?utiliser/', 'Inconvénients'],
            'nsp'             => ['Ne sait pas', '/ne (sais|sait|saurai[st]?) |aucune idee|pas d.?idee|^ne sais pas/', ''],
        ],
        'E5' => [
            'futur'       => ['Garder pour le futur / en cas de besoin', '/futur|plus ?tard|plutard|apres|reserve|besoin|reutilis|occasion|avenir|urgence|garder pour/', ''],
            'suffisance'  => ['Anciennes encore en bon état / déjà assez', '/ancien\w*.{0,40}(etat|forme|utilisable)|assez|beaucoup|sur ?plus|autres en utilisation/', ''],
            'etude'       => ['Anciennes rangées pour utiliser celles de l\'étude', '/etude/', ''],
            'distribution'=> ['Distributions irrégulières ou inéquitables', '/distribution|campagne|equitab|approvision|tarde|etat/', ''],
            'defauts'     => ['Défauts des moustiquaires (taille, durabilité, efficacité)', '/taill|court|petit|dechir|durabl|qualit|efficac/', ''],
            'insuffisance'=> ['Moustiquaires insuffisantes pour le ménage', '/insuffis|ne suffit pas|une seule/', ''],
            'partage'     => ['Partage / don / vente / autres usages', '/partag|donn|proche|vend|invit|jeter|autre fin/', ''],
            'conseil'     => ['Jugement négatif sur le stockage / réticence à dormir sous moustiquaire', '/conseil|ne font pas|bonne chose|pas bon de garder|n.?aiment pas|pas quelque chose qu.?il faut conserver/', ''],
        ],
        'commentaire_agent' => [
            'anciennes'   => ['Anciennes moustiquaires données / absentes du ménage', '/ancien/', ''],
            'insuffisance'=> ['Moustiquaires insuffisantes', '/insuffis/', ''],
            'etude'       => ['Moustiquaires de l\'étude non trouvées / problème signalé', '/etude|punaise|trouv/', ''],
            'deroulement' => ['Déroulement de l\'entretien (accueil, réticence)', '/ouvert|joie|reticen|discussion|accueil|refus/', ''],
        ],
    ];

    public static function normalize(string $t): string
    {
        $t = str_replace(['’', '‘', '`'], "'", $t);
        $t = mb_strtolower(Str::ascii($t));
        return trim(preg_replace('/\s+/', ' ', $t));
    }

    /** Réponse sans contenu : « RAS », « non », « non, je n'ai rien à dire », « je ne sais pas »… */
    private static function isEmpty(string $normalized): bool
    {
        $n = trim(preg_replace('/^((non|oui|ras|r a s)\b[\s,.!]*)+/', '', $normalized));
        if ($n === '') return true;
        return (bool) preg_match(self::NON_INFORMATIVE, $n)
            || (bool) preg_match('/^(je n.?ai|j.?ai) (plus |pas |deja )?(rien|tout dit|d.?autres? choses?|quelques? choses?|autre chose)( de plus| d.?autre| a (dire|dit|ajouter|completer|signaler))?.{0,30}$|^rien (de plus|pour l.?instant|d.?autre)\.?$/', $n);
    }

    public static function informative(string $t): bool
    {
        return !self::isEmpty(self::normalize($t));
    }

    /** Clés des thèmes d'une réponse (vide si non informative ou non classée) */
    public static function themesOf(string $question, string $text): array
    {
        $n = self::normalize($text);
        if (self::isEmpty($n)) return [];
        $out = [];
        foreach (self::CODEBOOK[$question] ?? [] as $key => [$label, $regex]) {
            if (preg_match($regex, $n)) $out[] = $key;
        }
        return $out;
    }

    /**
     * Analyse des réponses ouvertes : pour chaque question codée, fréquence de chaque thème
     * (global, par bras, par cohorte) et verbatims illustratifs. Les « Précisez Autre » sont
     * regroupés par réponse identique.
     * @param array $openAnswers AccumulationMiiService::openAnswers()
     */
    public static function analyse(array $openAnswers): array
    {
        $coded = [];
        $others = [];
        foreach ($openAnswers as $oa) {
            $name = $oa['name'];
            if (!isset(self::CODEBOOK[$name])) {
                if (str_ends_with($name, '_autre')) {
                    $groups = collect($oa['answers'])->groupBy(fn($a) => self::normalize($a['text']))
                        ->map(fn($g) => ['text' => $g->first()['text'], 'count' => $g->count()])
                        ->sortByDesc('count')->values()->all();
                    $others[] = ['name' => $name, 'label' => $oa['label'], 'section' => $oa['section'], 'n' => count($oa['answers']), 'groups' => $groups];
                }
                continue;
            }

            $answers = collect($oa['answers'])->map(fn($a) => $a + ['themes' => self::themesOf($name, $a['text']), 'informative' => self::informative($a['text'])]);
            $info    = $answers->where('informative', true);
            $nInfo   = $info->count();
            $byGroup = fn(string $field) => $info->groupBy($field)->map->count()->sortKeys()->all();

            $themes = [];
            foreach (self::CODEBOOK[$name] as $key => [$label, $regex, $group]) {
                $hits = $info->filter(fn($a) => in_array($key, $a['themes'], true));
                // Verbatims illustratifs : réponses distinctes, les plus explicites (longueur médiane) d'abord
                $examples = $hits->unique(fn($a) => self::normalize($a['text']))
                    ->sortByDesc(fn($a) => min(mb_strlen($a['text']), 220))->take(3)
                    ->map(fn($a) => ['text' => $a['text'], 'hh' => $a['hh'], 'bras' => $a['bras']])->values()->all();
                $themes[] = [
                    'key'      => $key,
                    'label'    => $label,
                    'group'    => $group,
                    'count'    => $hits->count(),
                    'bras'     => $hits->groupBy('bras')->map->count()->all(),
                    'cohorte'  => $hits->groupBy('cohorte')->map->count()->all(),
                    'examples' => $examples,
                ];
            }
            usort($themes, fn($a, $b) => [$a['group'] === '', $a['group'], -$a['count']] <=> [$b['group'] === '', $b['group'], -$b['count']]);

            $coded[] = [
                'name'         => $name,
                'label'        => $oa['label'],
                'section'      => $oa['section'],
                'n'            => $answers->count(),
                'nInfo'        => $nInfo,
                'nonInfo'      => $answers->count() - $nInfo,
                'unclassified' => $info->filter(fn($a) => $a['themes'] === [])->count(),
                'infoBras'     => $byGroup('bras'),
                'infoCohorte'  => $byGroup('cohorte'),
                'themes'       => $themes,
            ];
        }
        return ['coded' => $coded, 'others' => $others];
    }
}
