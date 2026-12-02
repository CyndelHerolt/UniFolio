<?php

namespace App\Service\Import;

use App\Entity\Bibliotheque;
use App\Entity\Departement;
use App\Entity\Enseignant;
use App\Entity\Etudiant;
use App\Entity\Groupe;
use App\Entity\Semestre;
use App\Entity\Users;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;

/**
 * CSV (en-têtes exacts) : type,username,email,nom,prenom,semestre_id,groupe_ids,departement_ids.
 * type : etudiant ou enseignant ; les cinq premières colonnes sont obligatoires.
 * Identifiants numériques existants : semestre_id et groupe_ids pour un étudiant,
 * departement_ids pour un enseignant ; les listes sont séparées par |, vides si absentes.
 * L'appelant décode le CSV en lignes associatives, ouvre et valide sa transaction,
 * puis appelle sendInvitations() uniquement après commit. Toute erreur annule le lot.
 */
class UserImport
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly VerifyEmailHelperInterface $verifyEmailHelper,
        private readonly MailerInterface $mailer,
        private readonly string $invitationFrom,
    ) {
    }

    /** @return Users[] Comptes créés, à conserver pour l'envoi après commit. */
    public function import(array $rows): array
    {
        $created = [];
        $usernames = [];
        $emails = [];
        foreach ($rows as $row) {
            foreach (['type', 'username', 'email', 'nom', 'prenom', 'semestre_id', 'groupe_ids', 'departement_ids'] as $key) {
                if (!isset($row[$key]) || !is_string($row[$key])) {
                    throw new \InvalidArgumentException('Colonne CSV manquante ou invalide : ' . $key);
                }
                $row[$key] = trim($row[$key]);
            }
            $username = $row['username'];
            $email = strtolower($row['email']);
            if ($username === '' || strlen($username) > 75 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255 || $row['nom'] === '' || $row['prenom'] === '' || mb_strlen($row['nom']) > 50 || mb_strlen($row['prenom']) > 50 || !in_array($row['type'], ['etudiant', 'enseignant'], true)) {
                throw new \InvalidArgumentException('Données utilisateur invalides.');
            }
            $repository = $this->entityManager->getRepository(Users::class);
            if (isset($usernames[$username]) || isset($emails[$email]) || $repository->findOneBy(['username' => $username]) || $repository->findOneBy(['email' => $email])) {
                continue;
            }
            $usernames[$username] = true;
            $emails[$email] = true;
            $class = $row['type'] === 'etudiant' ? Etudiant::class : Enseignant::class;
            if ($this->entityManager->getRepository($class)->findOneBy(['username' => $username])) {
                throw new \InvalidArgumentException('Profil existant pour ' . $username);
            }
            $profile = new $class();
            $profile->setUsername($username)->setNom($row['nom'])->setPrenom($row['prenom'])->setMailUniv($email);
            if ($profile instanceof Etudiant) {
                if ($row['departement_ids'] !== '') {
                    throw new \InvalidArgumentException('Départements réservés aux enseignants.');
                }
                if ($row['semestre_id'] !== '') {
                    $profile->setSemestre($this->resolve(Semestre::class, $row['semestre_id']));
                }
                foreach ($this->ids($row['groupe_ids']) as $id) {
                    $profile->addGroupe($this->resolve(Groupe::class, $id));
                }
                $profile->addBibliotheque(new Bibliotheque());
            } else {
                if ($row['semestre_id'] !== '' || $row['groupe_ids'] !== '') {
                    throw new \InvalidArgumentException('Semestre et groupes réservés aux étudiants.');
                }
                foreach ($this->ids($row['departement_ids']) as $id) {
                    $profile->addDepartement($this->resolve(Departement::class, $id));
                }
            }
            $user = (new Users())->setUsername($username)->setEmail($email)
                ->setRoles([$profile instanceof Etudiant ? 'ROLE_ETUDIANT' : 'ROLE_ENSEIGNANT'])
                ->setIsVerified(false);
            $user->setPassword($this->passwordHasher->hashPassword($user, bin2hex(random_bytes(32))));
            $profile->setUsers($user);
            $this->entityManager->persist($user);
            $created[] = $user;
        }
        return $created;
    }

    /** @param Users[] $users */
    public function sendInvitations(array $users): void
    {
        if ($this->entityManager->getConnection()->isTransactionActive()) {
            throw new \LogicException('Envoyer les invitations après le commit.');
        }
        foreach ($users as $user) {
            if (!$user instanceof Users || !$user->getId() || !$this->entityManager->contains($user) || $user->isIsVerified() || !$user->getEmail()) {
                throw new \InvalidArgumentException('Compte non persisté ou déjà activé.');
            }
            $signature = $this->verifyEmailHelper->generateSignature('app_import_activation', (string) $user->getId(), $user->getEmail(), ['id' => $user->getId()]);
            $this->mailer->send((new TemplatedEmail())
                ->from(new Address($this->invitationFrom, 'UniFolio Mail Bot'))
                ->to($user->getEmail())->subject('UniFolio - Invitation')
                ->htmlTemplate('import/invitation.html.twig')
                ->context(['link' => $signature->getSignedUrl()]));
        }
    }

    private function ids(string $value): array
    {
        return $value === '' ? [] : array_unique(explode('|', $value));
    }

    private function resolve(string $class, string $id): object
    {
        if (!preg_match('/^[1-9][0-9]*$/D', $id) || !($entity = $this->entityManager->find($class, $id))) {
            throw new \InvalidArgumentException('Structure introuvable : ' . $class . ' ' . $id);
        }
        return $entity;
    }
}