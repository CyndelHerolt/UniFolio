<?php

namespace App\Tests\Service\Import;

use App\Entity\Departement;
use App\Entity\Etudiant;
use App\Entity\Semestre;
use App\Entity\Users;
use App\Service\Import\UserImport;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;

class UserImportTest extends TestCase
{
    private function row(array $values = []): array
    {
        return array_replace(['type' => 'etudiant', 'username' => 'alice', 'email' => 'alice@example.org', 'nom' => 'Martin', 'prenom' => 'Alice', 'semestre_id' => '', 'groupe_ids' => '', 'departement_ids' => ''], $values);
    }

    public function testCreatesProfilesAndSkipsDuplicates(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $repo = $this->createMock(EntityRepository::class);
        $repo->method('findOneBy')->willReturn(null);
        $em->method('getRepository')->willReturn($repo);
        $semester = new Semestre();
        $department = new Departement();
        $em->method('find')->willReturnCallback(fn ($class, $id) => match ($class) {
            Semestre::class => $semester,
            Departement::class => $department,
            default => null,
        });
        $em->expects(self::exactly(2))->method('persist');
        $hasher = $this->createMock(UserPasswordHasherInterface::class);
        $passwords = [];
        $hasher->method('hashPassword')->willReturnCallback(function ($user, $password) use (&$passwords) {
            $passwords[] = $password;
            return 'hashed';
        });
        $service = new UserImport($em, $hasher, $this->createMock(VerifyEmailHelperInterface::class), $this->createMock(MailerInterface::class), 'sender@example.org');
        $users = $service->import([
            $this->row(['semestre_id' => '1']),
            $this->row(),
            $this->row(['type' => 'enseignant', 'username' => 'bob', 'email' => 'bob@example.org', 'departement_ids' => '2']),
        ]);
        self::assertCount(2, $users);
        self::assertInstanceOf(Etudiant::class, $users[0]->getEtudiant());
        self::assertSame($semester, $users[0]->getEtudiant()->getSemestre());
        self::assertSame($department, $users[1]->getEnseignant()->getEnseignantDepartements()->first()->getDepartement());
        self::assertContains('ROLE_ENSEIGNANT', $users[1]->getRoles());
        self::assertFalse($users[0]->isIsVerified());
        self::assertSame('hashed', $users[0]->getPassword());
        self::assertNotSame($passwords[0], $passwords[1]);
    }

    public function testExistingAccountIsIgnored(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $repo = $this->createMock(EntityRepository::class);
        $repo->method('findOneBy')->willReturn(new Users());
        $em->method('getRepository')->willReturn($repo);
        $em->expects(self::never())->method('persist');
        $service = new UserImport($em, $this->createMock(UserPasswordHasherInterface::class), $this->createMock(VerifyEmailHelperInterface::class), $this->createMock(MailerInterface::class), 'sender@example.org');
        self::assertSame([], $service->import([$this->row()]));
    }

    public function testUnknownStructureIsRejected(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $repo = $this->createMock(EntityRepository::class);
        $repo->method('findOneBy')->willReturn(null);
        $em->method('getRepository')->willReturn($repo);
        $em->method('find')->willReturn(null);
        $service = new UserImport($em, $this->createMock(UserPasswordHasherInterface::class), $this->createMock(VerifyEmailHelperInterface::class), $this->createMock(MailerInterface::class), 'sender@example.org');
        $this->expectException(\InvalidArgumentException::class);
        $service->import([$this->row(['semestre_id' => '999'])]);
    }

    public function testInvitationsCannotBeSentInsideTransaction(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $connection = $this->createMock(Connection::class);
        $connection->method('isTransactionActive')->willReturn(true);
        $em->method('getConnection')->willReturn($connection);
        $mailer = $this->createMock(MailerInterface::class);
        $mailer->expects(self::never())->method('send');
        $service = new UserImport($em, $this->createMock(UserPasswordHasherInterface::class), $this->createMock(VerifyEmailHelperInterface::class), $mailer, 'sender@example.org');
        $this->expectException(\LogicException::class);
        $service->sendInvitations([]);
    }
}