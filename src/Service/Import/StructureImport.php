<?php

namespace App\Service\Import;

use App\Entity\Annee;
use App\Entity\ApcApprentissageCritique;
use App\Entity\ApcNiveau;
use App\Entity\ApcParcours;
use App\Entity\ApcReferentiel;
use App\Entity\Competence;
use App\Entity\Departement;
use App\Entity\Diplome;
use App\Entity\Groupe;
use App\Entity\Semestre;
use App\Entity\TypeGroupe;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Importe des lignes CSV déjà décodées, indexées par nom de fichier sans extension.
 * Chaque ligne est un tableau associatif. Seul id est obligatoire pour les entités ;
 * les autres colonnes sont facultatives et une valeur vide signifie null (ou la
 * valeur par défaut de l'entité pour les booléens non nullables du parcours).
 * Les identifiants et références sont des entiers strictement positifs. Les
 * références peuvent désigner une ligne importée ou une entité existante.
 *
 * Fichiers et colonnes acceptés :
 * departements: id, libelle, logo_name, tel_contact, couleur, description
 * diplomes: id, libelle, sigle, departement_id, parcours_id
 * annees: id, libelle, ordre, libelle_long, opt_alternance, actif, diplome_id
 * semestres: id, libelle, ordre_annee, actif, nb_groupes_cm, nb_groupes_td,
 *   nb_groupes_tp, ordre_lmd, code_element, date_creation, date_modification, annee_id
 * types_groupes: id, libelle, mutualise, ordre_semestre, type
 * groupes: id, libelle, code_apogee, ordre, type_groupe_id, parcours_id
 * referentiels: id, libelle, description, annee_publication, departement_id
 * parcours: id, libelle, code, actif, formation_continue, referentiel_id
 * competences: id, libelle, nom_court, couleur, code, ue, referentiel_id
 * niveaux: id, libelle, ordre, competence_id, annee_id
 * apprentissages_critiques: id, libelle, code, niveau_id
 * type_groupe_semestres: type_groupe_id, semestre_id (les deux obligatoires)
 * niveau_parcours: niveau_id, parcours_id (les deux obligatoires)
 *
 * Les booléens acceptent 0 ou 1 ; les dates sont au format Y-m-d H:i:s.
 * Les doublons d'identifiant, les liens répétés ou existants et les références
 * absentes sont des erreurs. Aucun flush ni aucune transaction ne sont effectués.
 */
class StructureImport
{
    private const SCHEMA = [
        'departements' => [Departement::class, ['libelle' => 's255', 'logo_name' => 's50', 'tel_contact' => 's16', 'couleur' => 's16', 'description' => 's']],
        'diplomes' => [Diplome::class, ['libelle' => 's255', 'sigle' => 's40', 'departement_id' => 'r:departements:SetDepartement', 'parcours_id' => 'r:parcours:SetApcParcours']],
        'annees' => [Annee::class, ['libelle' => 's255', 'ordre' => 'i', 'libelle_long' => 's255', 'opt_alternance' => 'b', 'actif' => 'b', 'diplome_id' => 'r:diplomes:SetDiplome']],
        'semestres' => [Semestre::class, ['libelle' => 's255', 'ordre_annee' => 'i', 'actif' => 'b', 'nb_groupes_cm' => 'i', 'nb_groupes_td' => 'i', 'nb_groupes_tp' => 'i', 'ordre_lmd' => 'i', 'code_element' => 's20', 'date_creation' => 'd', 'date_modification' => 'd', 'annee_id' => 'r:annees:SetAnnee']],
        'types_groupes' => [TypeGroupe::class, ['libelle' => 's50', 'mutualise' => 'b', 'ordre_semestre' => 'i', 'type' => 's2']],
        'groupes' => [Groupe::class, ['libelle' => 's255', 'code_apogee' => 's50', 'ordre' => 'i', 'type_groupe_id' => 'r:types_groupes:SetTypeGroupe', 'parcours_id' => 'r:parcours:SetApcParcours']],
        'referentiels' => [ApcReferentiel::class, ['libelle' => 's255', 'description' => 's', 'annee_publication' => 'i', 'departement_id' => 'r:departements:SetDepartement']],
        'parcours' => [ApcParcours::class, ['libelle' => 's255', 'code' => 's10', 'actif' => 'B', 'formation_continue' => 'B', 'referentiel_id' => 'r:referentiels:SetApcReferentiel']],
        'competences' => [Competence::class, ['libelle' => 's255', 'nom_court' => 's50', 'couleur' => 's20', 'code' => 's20', 'ue' => 's20', 'referentiel_id' => 'r:referentiels:SetReferentiel']],
        'niveaux' => [ApcNiveau::class, ['libelle' => 's255', 'ordre' => 'i', 'competence_id' => 'r:competences:SetCompetences', 'annee_id' => 'r:annees:SetAnnees']],
        'apprentissages_critiques' => [ApcApprentissageCritique::class, ['libelle' => 's', 'code' => 's20', 'niveau_id' => 'r:niveaux:SetNiveaux']],
    ];

    private const LINKS = [
        'type_groupe_semestres' => ['type_groupe_id' => 'types_groupes', 'semestre_id' => 'semestres'],
        'niveau_parcours' => ['niveau_id' => 'niveaux', 'parcours_id' => 'parcours'],
    ];

    public function import(EntityManagerInterface $em, array $files): void
    {
        $objects = $rows = $links = [];
        foreach ($files as $name => $fileRows) {
            if (!isset(self::SCHEMA[$name]) && !isset(self::LINKS[$name])) {
                throw new \InvalidArgumentException("Fichier inconnu : $name");
            }
            if (!is_array($fileRows)) {
                throw new \InvalidArgumentException("Lignes invalides : $name");
            }
            foreach ($fileRows as $index => $row) {
                if (!is_array($row)) {
                    throw new \InvalidArgumentException("Ligne invalide : $name/$index");
                }
                $allowed = isset(self::SCHEMA[$name]) ? ['id' => true] + self::SCHEMA[$name][1] : self::LINKS[$name];
                if (array_diff_key($row, $allowed)) {
                    throw new \InvalidArgumentException("Colonne inconnue : $name/$index");
                }
                if (isset(self::LINKS[$name])) {
                    $pair = [];
                    foreach (self::LINKS[$name] as $column => $target) {
                        $pair[$column] = $this->positiveId($row[$column] ?? null, "$name/$index/$column");
                    }
                    $key = implode(':', $pair);
                    if (isset($links[$name][$key])) {
                        throw new \InvalidArgumentException("Lien dupliqué : $name/$index");
                    }
                    $links[$name][$key] = $pair;
                    continue;
                }
                $id = $this->positiveId($row['id'] ?? null, "$name/$index/id");
                if (isset($objects[$name][$id]) || $em->find(self::SCHEMA[$name][0], $id) !== null) {
                    throw new \InvalidArgumentException("Identifiant dupliqué : $name/$id");
                }
                $class = self::SCHEMA[$name][0];
                $objects[$name][$id] = (new $class())->setId($id);
                $rows[$name][$id] = $row;
            }
        }

        $resolve = function (string $target, mixed $value, string $where) use ($em, &$objects): object {
            $id = $this->positiveId($value, $where);
            $object = $objects[$target][$id] ?? $em->find(self::SCHEMA[$target][0], $id);
            if ($object === null) {
                throw new \InvalidArgumentException("Référence absente : $where ($target/$id)");
            }
            return $object;
        };

        foreach ($rows as $name => $entries) {
            foreach ($entries as $id => $row) {
                $object = $objects[$name][$id];
                foreach (self::SCHEMA[$name][1] as $column => $type) {
                    if (!array_key_exists($column, $row)) {
                        continue;
                    }
                    $value = $row[$column];
                    $where = "$name/$id/$column";
                    if (str_starts_with($type, 'r:')) {
                        [, $target, $method] = explode(':', $type);
                        if ($value !== null && $value !== '') {
                            $object->$method($resolve($target, $value, $where));
                        }
                    } else {
                        $method = 'set'.str_replace(' ', '', ucwords(str_replace('_', ' ', $column)));
                        $converted = $this->value($value, $type, $where);
                        if ($type !== 'B' || $converted !== null) {
                            $object->$method($converted);
                        }
                    }
                }
            }
        }
        $resolvedLinks = [];
        foreach ($links as $name => $pairs) {
            foreach ($pairs as $pair) {
                $entities = [];
                foreach (self::LINKS[$name] as $column => $target) {
                    $entities[] = $resolve($target, $pair[$column], "$name/$column");
                }
                [$owner, $other] = $entities;
                $collection = $name === 'type_groupe_semestres' ? $owner->getSemestre() : $owner->getApcParcours();
                if ($collection->contains($other)) {
                    throw new \InvalidArgumentException("Lien déjà présent : $name");
                }
                $resolvedLinks[] = [$name, $owner, $other];
            }
        }
        foreach ($objects as $entries) {
            foreach ($entries as $object) {
                $em->persist($object);
            }
        }
        foreach ($resolvedLinks as [$name, $owner, $other]) {
            if ($name === 'type_groupe_semestres') {
                $owner->addSemestre($other);
            } else {
                $owner->addApcParcour($other);
            }
        }
    }

    private function positiveId(mixed $value, string $where): int
    {
        if ((!is_string($value) && !is_int($value)) || !preg_match('/^[1-9][0-9]*$/D', (string) $value) || filter_var($value, FILTER_VALIDATE_INT) === false) {
            throw new \InvalidArgumentException("Identifiant invalide : $where");
        }
        return (int) $value;
    }

    private function value(mixed $value, string $type, string $where): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) && !is_int($value)) {
            throw new \InvalidArgumentException("Valeur invalide : $where");
        }
        $value = (string) $value;
        if ($type[0] === 's') {
            if (strlen($type) > 1 && mb_strlen($value) > (int) substr($type, 1)) {
                throw new \InvalidArgumentException("Valeur trop longue : $where");
            }
            return $value;
        }
        if ($type === 'i' && preg_match('/^-?(0|[1-9][0-9]*)$/D', $value) && filter_var($value, FILTER_VALIDATE_INT) !== false) {
            return (int) $value;
        }
        if (($type === 'b' || $type === 'B') && ($value === '0' || $value === '1')) {
            return $value === '1';
        }
        if ($type === 'd') {
            $date = \DateTime::createFromFormat('!Y-m-d H:i:s', $value);
            if ($date !== false && $date->format('Y-m-d H:i:s') === $value) {
                return $date;
            }
        }
        throw new \InvalidArgumentException("Valeur invalide : $where");
    }
}