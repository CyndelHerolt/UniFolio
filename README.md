# UniFolio

[![wakatime](https://wakatime.com/badge/user/593f8558-cce2-4776-b789-4f687a124d15/project/adb9500d-e615-45e9-977c-ac49faab9167.svg)](https://wakatime.com/badge/user/593f8558-cce2-4776-b789-4f687a124d15/project/adb9500d-e615-45e9-977c-ac49faab9167)

Un outil de création de portfolio à destination de l'IUT de Troyes.

## Installation

### Clonage du projet

    git clone https://github.com/CyndelHerolt/UniFolio.git
    cd UniFolio
    composer install ou composer update

### Mise à jours des infos

    cp .env .env.local

Mettre à jour le fichier .env.local avec vos informations

### Créer la database et importer les données

    bin/console doctrine:database:create

    // version courte
    bin/console d:d:c

Mettre à jour la database
    bin/console doctrine:schema:update --force

    // version courte
    bin/console d:s:u -f

### Installation des dépendances front

    npm install --force

ou

    yarn install --force

### Compilation des ressources front

    npm run encore dev --watch

ou

    yarn encore dev --watch

### Import CSV depuis l'administration

Le tableau de bord administrateur propose un import indépendant de l'intranet. Sélectionnez un ou plusieurs fichiers CSV UTF-8, avec une ligne d'en-tête et `;` comme séparateur. Chaque fichier porte exactement le nom indiqué ci-dessous, suivi de `.csv` ; les colonnes peuvent être omises sauf indication contraire. Les identifiants sont des entiers strictement positifs, choisis par l'établissement, et les colonnes `*_id` font référence à ces identifiants dans le même lot ou dans la base existante. Les valeurs vides sont nulles ; les booléens valent `0` ou `1` et les dates sont au format `AAAA-MM-JJ HH:MM:SS`.

| Fichier | Colonnes |
| --- | --- |
| `departements.csv` | `id`, `libelle`, `logo_name`, `tel_contact`, `couleur`, `description` |
| `diplomes.csv` | `id`, `libelle`, `sigle`, `departement_id`, `parcours_id` |
| `annees.csv` | `id`, `libelle`, `ordre`, `libelle_long`, `opt_alternance`, `actif`, `diplome_id` |
| `semestres.csv` | `id`, `libelle`, `ordre_annee`, `actif`, `nb_groupes_cm`, `nb_groupes_td`, `nb_groupes_tp`, `ordre_lmd`, `code_element`, `date_creation`, `date_modification`, `annee_id` |
| `types_groupes.csv` | `id`, `libelle`, `mutualise`, `ordre_semestre`, `type` |
| `groupes.csv` | `id`, `libelle`, `code_apogee`, `ordre`, `type_groupe_id`, `parcours_id` |
| `referentiels.csv` | `id`, `libelle`, `description`, `annee_publication`, `departement_id` |
| `parcours.csv` | `id`, `libelle`, `code`, `actif`, `formation_continue`, `referentiel_id` |
| `competences.csv` | `id`, `libelle`, `nom_court`, `couleur`, `code`, `ue`, `referentiel_id` |
| `niveaux.csv` | `id`, `libelle`, `ordre`, `competence_id`, `annee_id` |
| `apprentissages_critiques.csv` | `id`, `libelle`, `code`, `niveau_id` |
| `type_groupe_semestres.csv` | `type_groupe_id`, `semestre_id` |
| `niveau_parcours.csv` | `niveau_id`, `parcours_id` |
| `utilisateurs.csv` | `type`, `username`, `email`, `nom`, `prenom`, `semestre_id`, `groupe_ids`, `departement_ids` |

La colonne `id` est obligatoire pour les entités ; les deux colonnes des fichiers de relations sont obligatoires. Pour `utilisateurs.csv`, toutes les colonnes doivent être présentes : `type` vaut `etudiant` ou `enseignant`, les cinq premières valeurs sont obligatoires ; `semestre_id` et `groupe_ids` concernent les étudiants, `departement_ids` les enseignants. Les listes d'identifiants sont séparées par `|`. Exemple :

```csv
type;username;email;nom;prenom;semestre_id;groupe_ids;departement_ids
etudiant;alice;alice@example.org;Martin;Alice;1;1|2;
enseignant;jean;jean@example.org;Dupont;Jean;;;1
```

L'import ne supprime aucune donnée : un identifiant de structure ou un lien déjà présent, une référence absente ou une donnée invalide annule le lot. Les utilisateurs déjà présents (identifiant ou adresse mail) sont ignorés. Configurez `MAILER_DSN`, `IMPORT_INVITATION_FROM` et l'URL publique HTTPS avant l'import : les nouveaux utilisateurs reçoivent un lien temporaire pour définir leur mot de passe. Si un envoi échoue ou si le lien expire, l'administrateur peut renvoyer une invitation depuis la page d'import.


## Licence

[MPL-2.0](https://choosealicense.com/licenses/mpl-2.0/)
