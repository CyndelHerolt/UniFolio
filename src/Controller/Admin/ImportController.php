<?php

namespace App\Controller\Admin;

use App\Entity\Users;
use App\Service\Import\CsvFiles;
use App\Service\Import\StructureImport;
use App\Service\Import\UserImport;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_ADMIN')]
class ImportController extends AbstractController
{
    public function index(Request $request, CsvFiles $csv, StructureImport $structure, UserImport $users, EntityManagerInterface $em): Response
    {
        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('import', $request->request->getString('_token'))) {
                throw $this->createAccessDeniedException();
            }
            try {
                $files = $csv->read($request->files->all('files'));
                $userRows = $files['utilisateurs'] ?? [];
                unset($files['utilisateurs']);
                $connection = $em->getConnection();
                $connection->beginTransaction();
                try {
                    $structure->import($em, $files);
                    $em->flush();
                    $created = $users->import($userRows);
                    $em->flush();
                    $connection->commit();
                } catch (\Throwable $e) {
                    $connection->rollBack();
                    throw $e;
                }
            } catch (\InvalidArgumentException $e) {
                $this->addFlash('danger', 'Import annulé : ' . $e->getMessage());
                return $this->redirectToRoute('admin_import');
            }

            $failed = [];
            foreach ($created as $user) {
                try {
                    $users->sendInvitations([$user]);
                } catch (\Throwable $e) {
                    $failed[] = $user->getUsername();
                }
            }
            $this->addFlash('success', sprintf('Import terminé : %d compte(s) créé(s).', count($created)));
            if ($failed) {
                $this->addFlash('danger', 'Invitation non envoyée pour : ' . implode(', ', $failed) . '. Utilisez le formulaire de renvoi après correction du service de messagerie.');
            }
            return $this->redirectToRoute('admin_import');
        }
        return $this->render('import/index.html.twig');
    }

    #[Route('/admin/import/invitation', name: 'admin_import_invitation', methods: ['POST'])]
    public function resend(Request $request, UserImport $import, EntityManagerInterface $em): Response
    {
        if (!$this->isCsrfTokenValid('import_invitation', $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $user = $em->getRepository(Users::class)->findOneBy(['username' => trim($request->request->getString('username'))]);
        if (!$user || $user->isIsVerified()) {
            $this->addFlash('danger', 'Compte introuvable ou déjà activé.');
        } else {
            try {
                $import->sendInvitations([$user]);
                $this->addFlash('success', 'Invitation envoyée.');
            } catch (\Throwable $e) {
                $this->addFlash('danger', 'Envoi impossible. Vérifiez la configuration de la messagerie.');
            }
        }
        return $this->redirectToRoute('admin_import');
    }
}