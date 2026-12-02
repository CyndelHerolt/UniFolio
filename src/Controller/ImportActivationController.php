<?php

namespace App\Controller;

use App\Entity\Users;
use App\Form\ChangePasswordFormType;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use SymfonyCasts\Bundle\VerifyEmail\Exception\VerifyEmailExceptionInterface;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;

class ImportActivationController extends AbstractController
{
    #[Route('/invitation/{id}', name: 'app_import_activation', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function activate(int $id, Request $request, EntityManagerInterface $entityManager, VerifyEmailHelperInterface $helper, UserPasswordHasherInterface $hasher): Response
    {
        $user = $entityManager->find(Users::class, $id);
        if (!$user || $user->isIsVerified() || !$user->getEmail()) {
            throw $this->createNotFoundException();
        }
        try {
            $helper->validateEmailConfirmationFromRequest($request, (string) $id, $user->getEmail());
        } catch (VerifyEmailExceptionInterface $e) {
            throw $this->createNotFoundException('Invitation invalide ou expirée.', $e);
        }
        $form = $this->createForm(ChangePasswordFormType::class);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->wrapInTransaction(function () use ($entityManager, $user, $hasher, $form, $helper, $request, $id) {
                $entityManager->refresh($user, LockMode::PESSIMISTIC_WRITE);
                if ($user->isIsVerified() || !$user->getEmail()) {
                    throw $this->createNotFoundException();
                }
                try {
                    $helper->validateEmailConfirmationFromRequest($request, (string) $id, $user->getEmail());
                } catch (VerifyEmailExceptionInterface $e) {
                    throw $this->createNotFoundException('Invitation invalide ou expirée.', $e);
                }
                $user->setPassword($hasher->hashPassword($user, $form->get('plainPassword')->getData()));
                $user->setIsVerified(true);
            });
            return $this->redirectToRoute('app_login');
        }
        $response = $this->render('import/activation.html.twig', ['form' => $form->createView()]);
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Cache-Control', 'no-store, private');
        return $response;
    }
}