<?php

namespace App\Tests\Controller;

use App\Controller\ImportActivationController;
use App\Entity\Users;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;

class ImportActivationControllerTest extends TestCase
{
    public function testAlreadyActivatedAccountIsRejected(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('find')->willReturn((new Users())->setIsVerified(true)->setEmail('alice@example.org'));
        $this->expectException(NotFoundHttpException::class);
        (new ImportActivationController())->activate(1, Request::create('/invitation/1'), $em, $this->createMock(VerifyEmailHelperInterface::class), $this->createMock(UserPasswordHasherInterface::class));
    }
}