<?php

namespace App\Tests\Service\Import;

use App\Entity\Bibliotheque;
use App\Entity\Users;
use App\Kernel;
use App\Service\Import\UserImport;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use SymfonyCasts\Bundle\VerifyEmail\Model\VerifyEmailSignatureComponents;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;

class UserImportPersistenceTest extends TestCase
{
    public function testStudentProfileAndLibraryArePersisted(): void
    {
        $previousUrl = $_SERVER['DATABASE_URL'] ?? null;
        $previousEnvUrl = $_ENV['DATABASE_URL'] ?? null;
        $_SERVER['DATABASE_URL'] = 'sqlite:///:memory:';
        $_ENV['DATABASE_URL'] = 'sqlite:///:memory:';
        $kernel = new Kernel('test', true);
        try {
            $kernel->boot();
            $container = $kernel->getContainer()->get('test.service_container');
            $em = $container->get('doctrine')->getManager();
            (new SchemaTool($em))->createSchema($em->getMetadataFactory()->getAllMetadata());
            $verify = $this->createMock(VerifyEmailHelperInterface::class);
            $verify->method('generateSignature')->willReturn(new VerifyEmailSignatureComponents(new \DateTimeImmutable('+1 hour'), 'https://example.org/invitation', time()));
            $mailer = $this->createMock(MailerInterface::class);
            $mailer->expects(self::once())->method('send')->willReturnCallback(function (Email $email): void {
                self::assertSame('sender@example.org', $email->getFrom()[0]->getAddress());
                self::assertSame('alice@example.org', $email->getTo()[0]->getAddress());
            });
            $import = new UserImport($em, $this->createMock(UserPasswordHasherInterface::class), $verify, $mailer, 'sender@example.org');
            $users = $import->import([[
                'type' => 'etudiant', 'username' => 'alice', 'email' => 'alice@example.org',
                'nom' => 'Martin', 'prenom' => 'Alice', 'semestre_id' => '', 'groupe_ids' => '', 'departement_ids' => '',
            ]]);
            $em->flush();
            $id = $users[0]->getId();
            $em->clear();

            $user = $em->find(Users::class, $id);
            self::assertNotNull($user);
            $student = $user->getEtudiant();
            self::assertNotNull($student);
            self::assertSame('alice', $student->getUsername());
            self::assertSame($id, $student->getUsers()->getId());
            $libraries = $em->getRepository(Bibliotheque::class)->findBy(['etudiant' => $student]);
            self::assertCount(1, $libraries);
            self::assertSame($student->getId(), $libraries[0]->getEtudiant()->getId());
            $import->sendInvitations([$user]);
        } finally {
            $kernel->shutdown();
            if ($previousUrl === null) {
                unset($_SERVER['DATABASE_URL']);
            } else {
                $_SERVER['DATABASE_URL'] = $previousUrl;
            }
            if ($previousEnvUrl === null) {
                unset($_ENV['DATABASE_URL']);
            } else {
                $_ENV['DATABASE_URL'] = $previousEnvUrl;
            }
        }
    }
}