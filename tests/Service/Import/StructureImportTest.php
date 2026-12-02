<?php

namespace App\Tests\Service\Import;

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
use App\Service\Import\StructureImport;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class StructureImportTest extends TestCase
{
    public function testDoctrinePersistsRelationships(): void
    {
        $config = ORMSetup::createAttributeMetadataConfiguration([dirname(__DIR__, 3).'/src/Entity'], true);
        $config->enableNativeLazyObjects(true);
        $em = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $config), $config);
        $em->getConnection()->executeStatement('PRAGMA foreign_keys = ON');
        $classes = [Departement::class, Diplome::class, Annee::class, Semestre::class, TypeGroupe::class, Groupe::class, ApcReferentiel::class, ApcParcours::class, Competence::class, ApcNiveau::class, ApcApprentissageCritique::class];
        (new SchemaTool($em))->createSchema(array_map($em->getClassMetadata(...), $classes));

        (new StructureImport())->import($em, [
            'apprentissages_critiques' => [['id' => '11', 'libelle' => 'Apprentissage', 'code' => 'AC1', 'niveau_id' => '10']],
            'niveaux' => [['id' => '10', 'libelle' => 'Niveau', 'ordre' => '2', 'competence_id' => '9', 'annee_id' => '3']],
            'competences' => [['id' => '9', 'libelle' => 'Compétence', 'nom_court' => 'Court', 'couleur' => 'bleu', 'code' => 'C1', 'ue' => 'UE1', 'referentiel_id' => '7']],
            'parcours' => [['id' => '8', 'libelle' => 'Parcours', 'code' => 'P1', 'actif' => '0', 'formation_continue' => '1', 'referentiel_id' => '7']],
            'referentiels' => [['id' => '7', 'libelle' => 'Référentiel', 'description' => 'Description', 'annee_publication' => '2025', 'departement_id' => '1']],
            'groupes' => [['id' => '6', 'libelle' => 'Groupe', 'code_apogee' => 'AP', 'ordre' => '3', 'type_groupe_id' => '5', 'parcours_id' => '8']],
            'types_groupes' => [['id' => '5', 'libelle' => 'Type', 'mutualise' => '1', 'ordre_semestre' => '2', 'type' => 'TD']],
            'semestres' => [['id' => '4', 'libelle' => 'Semestre', 'ordre_annee' => '1', 'actif' => '1', 'nb_groupes_cm' => '1', 'nb_groupes_td' => '2', 'nb_groupes_tp' => '3', 'ordre_lmd' => '4', 'code_element' => 'EL', 'date_creation' => '2025-01-02 12:30:00', 'date_modification' => '2025-02-03 14:15:00', 'annee_id' => '3']],
            'annees' => [['id' => '3', 'libelle' => 'Année', 'ordre' => '1', 'libelle_long' => 'Année longue', 'opt_alternance' => '1', 'actif' => '0', 'diplome_id' => '2']],
            'diplomes' => [['id' => '2', 'libelle' => 'Diplôme', 'sigle' => 'BUT', 'departement_id' => '1', 'parcours_id' => '8']],
            'departements' => [['id' => '1', 'libelle' => 'Informatique', 'logo_name' => 'logo', 'tel_contact' => '0123456789', 'couleur' => 'rouge', 'description' => 'Département']],
            'type_groupe_semestres' => [['type_groupe_id' => '5', 'semestre_id' => '4']],
            'niveau_parcours' => [['niveau_id' => '10', 'parcours_id' => '8']],
        ]);
        $em->flush();
        $em->clear();
        foreach (array_combine($classes, [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11]) as $class => $id) {
            self::assertSame($id, $em->find($class, $id)->getId());
        }
        self::assertSame(1, $em->find(Diplome::class, 2)->getDepartement()->getId());
        self::assertSame(8, $em->find(Diplome::class, 2)->getApcParcours()->getId());
        self::assertSame(2, $em->find(Annee::class, 3)->getDiplome()->getId());
        self::assertSame(3, $em->find(Semestre::class, 4)->getAnnee()->getId());
        self::assertSame(5, $em->find(Groupe::class, 6)->getTypeGroupe()->getId());
        self::assertSame(8, $em->find(Groupe::class, 6)->getApcParcours()->getId());
        self::assertSame(1, $em->find(ApcReferentiel::class, 7)->getDepartement()->getId());
        self::assertSame(7, $em->find(ApcParcours::class, 8)->getApcReferentiel()->getId());
        self::assertSame(7, $em->find(Competence::class, 9)->getReferentiel()->getId());
        self::assertSame(9, $em->find(ApcNiveau::class, 10)->getCompetences()->getId());
        self::assertSame(3, $em->find(ApcNiveau::class, 10)->getAnnees()->getId());
        self::assertSame(4, $em->find(TypeGroupe::class, 5)->getSemestre()->first()->getId());
        self::assertSame(8, $em->find(ApcNiveau::class, 10)->getApcParcours()->first()->getId());
        self::assertSame(10, $em->find(ApcApprentissageCritique::class, 11)->getNiveaux()->getId());
        self::assertSame('Informatique', $em->find(Departement::class, 1)->getLibelle());
        self::assertSame('BUT', $em->find(Diplome::class, 2)->getSigle());
        self::assertTrue($em->find(Annee::class, 3)->isOptAlternance());
        self::assertSame('2025-02-03 14:15:00', $em->find(Semestre::class, 4)->getDateModification()->format('Y-m-d H:i:s'));
        self::assertSame('TD', $em->find(TypeGroupe::class, 5)->getType());
        self::assertSame('AP', $em->find(Groupe::class, 6)->getCodeApogee());
        self::assertSame(2025, $em->find(ApcReferentiel::class, 7)->getAnneePublication());
        self::assertFalse($em->find(ApcParcours::class, 8)->isActif());
        self::assertTrue($em->find(ApcParcours::class, 8)->isFormationContinue());
        self::assertSame('UE1', $em->find(Competence::class, 9)->getUe());
        self::assertSame(2, $em->find(ApcNiveau::class, 10)->getOrdre());
        self::assertSame('AC1', $em->find(ApcApprentissageCritique::class, 11)->getCode());

        (new StructureImport())->import($em, [
            'diplomes' => [['id' => '42', 'departement_id' => '1']],
            'parcours' => [['id' => '43', 'referentiel_id' => '7']],
            'niveau_parcours' => [['niveau_id' => '10', 'parcours_id' => '43']],
        ]);
        $em->flush();
        $em->clear();
        self::assertSame(1, $em->find(Diplome::class, 42)->getDepartement()->getId());
        self::assertTrue($em->find(ApcParcours::class, 43)->isActif());
        self::assertFalse($em->find(ApcParcours::class, 43)->isFormationContinue());
        self::assertCount(2, $em->find(ApcNiveau::class, 10)->getApcParcours());

        foreach ([['departements' => [['id' => '1']]], ['niveau_parcours' => [['niveau_id' => '10', 'parcours_id' => '43']]]] as $duplicate) {
            try {
                (new StructureImport())->import($em, $duplicate);
                self::fail('Un doublon déjà enregistré doit être refusé');
            } catch (\InvalidArgumentException $exception) {
                self::assertNotSame('', $exception->getMessage());
            }
        }
    }
    public function testImportsTheWholeGraphRegardlessOfFileOrder(): void
    {
        $persisted = [];
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('find')->willReturn(null);
        $em->expects(self::exactly(11))->method('persist')->willReturnCallback(function ($entity) use (&$persisted): void {
            $persisted[$entity::class] = $entity;
        });
        $em->expects(self::never())->method('flush');
        $em->expects(self::never())->method('remove');

        (new StructureImport())->import($em, [
            'niveau_parcours' => [['niveau_id' => '10', 'parcours_id' => '8']],
            'type_groupe_semestres' => [['type_groupe_id' => '5', 'semestre_id' => '4']],
            'apprentissages_critiques' => [['id' => '11', 'niveau_id' => '10', 'code' => 'AC1']],
            'niveaux' => [['id' => '10', 'competence_id' => '9', 'annee_id' => '3']],
            'competences' => [['id' => '9', 'referentiel_id' => '7']],
            'parcours' => [['id' => '8', 'referentiel_id' => '7', 'actif' => '0', 'formation_continue' => '1']],
            'referentiels' => [['id' => '7', 'departement_id' => '1']],
            'groupes' => [['id' => '6', 'type_groupe_id' => '5', 'parcours_id' => '8']],
            'types_groupes' => [['id' => '5', 'type' => 'TP']],
            'semestres' => [['id' => '4', 'annee_id' => '3', 'date_creation' => '2025-01-02 12:30:00']],
            'annees' => [['id' => '3', 'diplome_id' => '2', 'ordre' => '1', 'actif' => '1']],
            'diplomes' => [['id' => '2', 'departement_id' => '1', 'parcours_id' => '8']],
            'departements' => [['id' => '1', 'libelle' => 'Informatique']],
        ]);
        self::assertSame($persisted[Departement::class], $persisted[Diplome::class]->getDepartement());
        self::assertSame($persisted[ApcParcours::class], $persisted[Diplome::class]->getApcParcours());
        self::assertSame($persisted[Diplome::class], $persisted[Annee::class]->getDiplome());
        self::assertSame($persisted[Annee::class], $persisted[Semestre::class]->getAnnee());
        self::assertTrue($persisted[TypeGroupe::class]->getSemestre()->contains($persisted[Semestre::class]));
        self::assertSame($persisted[TypeGroupe::class], $persisted[Groupe::class]->getTypeGroupe());
        self::assertSame($persisted[ApcParcours::class], $persisted[Groupe::class]->getApcParcours());
        self::assertSame($persisted[Departement::class], $persisted[ApcReferentiel::class]->getDepartement());
        self::assertSame($persisted[ApcReferentiel::class], $persisted[ApcParcours::class]->getApcReferentiel());
        self::assertSame($persisted[ApcReferentiel::class], $persisted[Competence::class]->getReferentiel());
        self::assertSame($persisted[Competence::class], $persisted[ApcNiveau::class]->getCompetences());
        self::assertSame($persisted[Annee::class], $persisted[ApcNiveau::class]->getAnnees());
        self::assertTrue($persisted[ApcNiveau::class]->getApcParcours()->contains($persisted[ApcParcours::class]));
        self::assertSame($persisted[ApcNiveau::class], $persisted[ApcApprentissageCritique::class]->getNiveaux());
        self::assertFalse($persisted[ApcParcours::class]->isActif());
        self::assertTrue($persisted[ApcParcours::class]->isFormationContinue());
        self::assertSame('2025-01-02 12:30:00', $persisted[Semestre::class]->getDateCreation()->format('Y-m-d H:i:s'));
    }

    public function testExistingReferencesAndLinks(): void
    {
        $department = (new Departement())->setId(1);
        $type = (new TypeGroupe())->setId(2);
        $semester = (new Semestre())->setId(3);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('find')->willReturnCallback(fn ($class, $id) => match ([$class, $id]) {
            [Departement::class, 1] => $department,
            [TypeGroupe::class, 2] => $type,
            [Semestre::class, 3] => $semester,
            default => null,
        });
        $em->expects(self::once())->method('persist')->willReturnCallback(function ($entity) use ($department): void {
            self::assertSame($department, $entity->getDepartement());
        });
        (new StructureImport())->import($em, ['diplomes' => [['id' => '4', 'departement_id' => '1']], 'type_groupe_semestres' => [['type_groupe_id' => '2', 'semestre_id' => '3']]]);
        self::assertTrue($type->getSemestre()->contains($semester));
    }

    #[DataProvider('invalidInputs')]
    public function testInvalidInputDoesNotPersist(array $files): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('find')->willReturn(null);
        $em->expects(self::never())->method('persist');
        $this->expectException(\InvalidArgumentException::class);
        (new StructureImport())->import($em, $files);
    }

    public static function invalidInputs(): iterable
    {
        yield 'duplicate id' => [['departements' => [['id' => '1'], ['id' => '1']]]];
        yield 'missing reference' => [['annees' => [['id' => '1', 'diplome_id' => '8']]]];
        yield 'duplicate link' => [['niveau_parcours' => [['niveau_id' => '1', 'parcours_id' => '2'], ['niveau_id' => '1', 'parcours_id' => '2']]]];
        yield 'missing link endpoint' => [['niveau_parcours' => [['niveau_id' => '1']]]];
        yield 'bad boolean' => [['annees' => [['id' => '1', 'actif' => 'yes']]]];
        yield 'bad date' => [['semestres' => [['id' => '1', 'date_creation' => '2025-02-30 00:00:00']]]];
        yield 'unknown column' => [['groupes' => [['id' => '1', 'wrong' => 'x']]]];
        yield 'unknown file' => [['utilisateurs' => []]];
        yield 'invalid id' => [['departements' => [['id' => '01']]]];
        yield 'too long' => [['types_groupes' => [['id' => '1', 'type' => 'ABC']]]];
    }

    public function testExistingIdAndExistingLinkAreRejected(): void
    {
        $type = (new TypeGroupe())->setId(2);
        $semester = (new Semestre())->setId(3);
        $type->addSemestre($semester);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('find')->willReturnCallback(fn ($class, $id) => match ([$class, $id]) {
            [TypeGroupe::class, 2] => $type,
            [Semestre::class, 3] => $semester,
            default => null,
        });
        $em->expects(self::never())->method('persist');
        foreach ([['types_groupes' => [['id' => '2']]], ['type_groupe_semestres' => [['type_groupe_id' => '2', 'semestre_id' => '3']]]] as $files) {
            try {
                (new StructureImport())->import($em, $files);
                self::fail('Une erreur était attendue');
            } catch (\InvalidArgumentException $exception) {
                self::assertNotSame('', $exception->getMessage());
            }
        }
    }
}