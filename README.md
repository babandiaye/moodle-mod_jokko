# Jokko — Plugin Moodle

Plugin d'activité Moodle qui intègre le protocole de messagerie Matrix (déployé sous la marque **Jokko** pour l'UNCHK). Basé sur le projet original [`matrix-org/moodle-mod_matrix`](https://github.com/matrix-org/moodle-mod_matrix) d'Element (New Vector Ltd).

> **Remarque** : le nom technique du plugin reste `mod_matrix` (component, tables DB, namespace), ce qui permet la compatibilité avec l'upstream et évite une migration structurelle. Seule l'**interface utilisateur** affiche "Jokko".

## Fonctionnalités

- Ajoute une activité Moodle qui crée un salon Matrix lié à un cours ou à un groupe
- Ajoute un champ de profil utilisateur pour l'identifiant Matrix (`@user:homeserver`)
- Synchronise automatiquement les membres des salons lors des inscriptions et modifications de groupes
- Propose automatiquement un identifiant Matrix dérivé de l'adresse email de l'utilisateur
- Deux cibles d'ouverture : `matrix.to` ou une instance Element Web configurée
- Page **Salons** repensée : fiche détaillée façon BigBlueButton (statut, participants autorisés, accès, date de création, bouton « Entrer dans le salon »)
- Disponible en **anglais** et en **français**

## Installation

1. Télécharger l'archive `matrix.zip` depuis la page *Releases* de ce dépôt.
2. Se connecter à Moodle en tant qu'administrateur.
3. Aller dans **Administration du site → Plugins → Installer les plugins**.
4. Déposer le fichier ZIP dans la zone d'upload et lancer l'installation.
5. Valider la mise à jour de la base de données quand Moodle la propose.

La racine du ZIP doit être un dossier nommé `matrix` (contrainte Moodle : le nom doit correspondre à `$plugin->component`).

## Configuration

Après installation : **Administration → Plugins → Modules d'activité → Jokko**.

| Paramètre | Description |
|---|---|
| **URL du homeserver** | URL du serveur Matrix (ex. `https://jokko.unchk.sn`). Sert aussi de base pour générer les identifiants utilisateurs. |
| **Jeton d'accès** | Token du bot Matrix utilisé pour créer les salons et inviter les membres. |
| **URL d'Element Web** | Instance Element personnalisée (optionnelle). Si vide, les liens ouvrent `matrix.to`. |

## Génération automatique des identifiants Matrix

Quand un utilisateur accède à une activité Jokko sans identifiant Matrix renseigné, le plugin compose automatiquement :

```
@{partie-locale-de-l-email}:{host-du-homeserver}
```

| Email | URL homeserver configurée | Identifiant généré |
|---|---|---|
| `pabn@gmail.com` | `https://jokko.unchk.sn` | `@pabn:jokko.unchk.sn` |
| `baba.ndiaye2@unchk.edu.sn` | `https://jokko.unchk.sn` | `@baba.ndiaye2:jokko.unchk.sn` |

### Méthodes d'authentification supportées

La génération automatique est active pour les utilisateurs créés via l'une des méthodes suivantes :

- `oidc` (OpenID Connect)
- `cas` (CAS)
- `manual` (création manuelle)
- `ldap` (LDAP)
- `shibboleth` (Shibboleth)

Pour les autres méthodes, l'utilisateur doit saisir son identifiant manuellement. La liste est contrôlée par la constante `SUPPORTED_AUTH_METHODS` dans [`src/Plugin/Infrastructure/MoodleFunctionBasedMatrixUserIdLoader.php`](src/Plugin/Infrastructure/MoodleFunctionBasedMatrixUserIdLoader.php).

## Propriétés des salons créés

- **Visibilité** : `private_chat` — accès uniquement sur invitation du bot
- **Historique** : `shared` — lisible par tous les membres à partir du moment où ils rejoignent
- **Accès invité** : `forbidden`
- **Version de salon** : celle que le serveur Matrix utilise par défaut (le plugin ne la fixe pas). Le plugin la lit dans `GET /_matrix/client/v3/capabilities` et garde aussi en cache (MUC `mod_matrix/serverinfo`, 4 h) l'identifiant de son compte (`/account/whoami`).
- **Droits du compte du plugin** : en version **10**, le compte créateur figure à 100 dans `m.room.power_levels.users`. À partir de la version **12** (et pour `org.matrix.hydra.11`), les créateurs ont des droits illimités (MSC4289) et ne doivent plus apparaître dans `users` : le plugin ne les y met plus, ni à la création ni lors des mises à jour des droits (promotion d'un enseignant, synchronisation). Pour un salon existant, la version et les créateurs sont lus dans `m.room.create` (`sender` et `additional_creators`). Version inconnue ou serveur injoignable : comportement historique, avec un message dans le journal.
- **Chiffrement de bout en bout** : **activé** (algorithme Megolm `m.megolm.v1.aes-sha2`), défini une fois pour toutes à la création du salon — l'événement `m.room.create` est immuable côté protocole Matrix, ce réglage ne peut donc pas être changé après coup pour un salon existant.
  ⚠️ **Point de vigilance** : combiné à l'**invitation paresseuse** (un utilisateur n'est invité qu'au moment où il clique sur « Entrer dans le salon », donc potentiellement bien après les premiers messages), un nouvel arrivant ne peut déchiffrer l'historique que si son client récupère les clés de session Megolm auprès d'un appareil déjà présent dans le salon. Ce partage de clés d'historique repose sur [MSC3061](https://github.com/matrix-org/matrix-spec-proposals/blob/main/proposals/3061-sharing-keys-for-past-messages.md) (activé par `history_visibility: shared`, déjà en place ici) et suppose un client Element à jour ainsi qu'au moins un appareil en ligne détenteur des clés, ou une sauvegarde de clés côté serveur configurée. À défaut, les messages antérieurs à l'arrivée d'un membre resteront marqués « impossible à déchiffrer ». Ce comportement doit être vérifié en conditions réelles (client Element utilisé, config Synapse) plutôt que supposé acquis.

## Page Salons

Lorsqu'un utilisateur ouvre une activité Jokko, la liste des salons accessibles s'affiche
sous forme de **fiches détaillées** inspirées de l'interface BigBlueButton (rendu par
[`src/Plugin/Infrastructure/Action/ListRoomsAction.php`](src/Plugin/Infrastructure/Action/ListRoomsAction.php)).

Chaque fiche présente :

- une **icône de discussion** et le **nom du salon** (cours, ou cours + groupe) ;
- ✅ le **statut** (« Ce salon est prêt. Vous pouvez le rejoindre maintenant. ») ;
- 👥 les **participants autorisés** (*Tous les participants* ou le nom du groupe) ;
- 🔓 le **niveau d'accès** ;
- 📅 la **date de création** du salon ;
- un bouton principal **« Entrer dans le salon »** qui ouvre le salon dans un nouvel onglet.

La mise en page est responsive : sur petit écran, la fiche passe en colonne et le bouton occupe
toute la largeur. Les salons sont filtrés selon les groupes visibles par l'utilisateur (le
personnel voit tous les salons).

## Différences par rapport au projet upstream

Cette version apporte les changements suivants par rapport à [`matrix-org/moodle-mod_matrix`](https://github.com/matrix-org/moodle-mod_matrix) :

| Domaine | Changement |
|---|---|
| Branding | Libellés "Matrix" remplacés par "Jokko" dans toute l'UI (plugin name, activité, messages, erreurs, aide). |
| Langues | Ajout de la traduction française complète ([`lang/fr/matrix.php`](lang/fr/matrix.php)). |
| Génération auto | Extraction du `localpart` à partir de l'email (au lieu du username) + support multi-auth. |
| Configuration | Le host du homeserver est dérivé de la configuration admin — plus de valeur codée en dur. |
| Sécurité salons | Chiffrement E2E actif par défaut (Megolm, avec `private_chat` conservé) — voir la remarque sur son interaction avec l'invitation paresseuse dans « Propriétés des salons créés ». |
| Page Salons | Refonte de la liste des salons en fiches détaillées façon BigBlueButton (statut, participants, accès, date de création, bouton « Entrer dans le salon »). |
| Correctifs | `return` manquant dans `ListRoomsAction`, type de paramètre de `groups_get_activity_allowed_groups`. |

## Pré-requis

- Moodle **3.9 LTS** ou supérieur
- PHP **7.4+** (testé jusqu'à PHP 8.3)
- Extensions PHP : `curl`, `json`
- Un homeserver Matrix accessible et un compte bot avec un token d'accès

## Licence

Apache-2.0 — voir [`LICENSE`](LICENSE).

## Crédits

- **Projet original** : [matrix-org/moodle-mod_matrix](https://github.com/matrix-org/moodle-mod_matrix) — New Vector Ltd (Element) et Andreas Möller.
- **Adaptation Jokko / UNCHK** : Université Numérique Cheikh Hamidou Kane.

## Journal des modifications

### 1.4.0 (2026121800)

- Compatibilité avec les salons Matrix **version 12** (Synapse ≥ 1.163, MSC4289). Le compte créateur n'est plus inscrit dans `power_level_content_override.users` quand la version par défaut du serveur est ≥ 12 ou vaut `org.matrix.hydra.11`. Cela corrige l'erreur `400 Creator user … must not appear in content.users` à la création d'une activité. Rien ne change en version 10.
- Les mises à jour des droits d'un salon existant (promotion d'un enseignant, synchronisation) lisent sa version et ses créateurs dans `m.room.create` et n'envoient jamais un créateur privilégié dans `users`.
- Version par défaut du serveur et compte du plugin gardés en cache MUC (`serverinfo`, 4 h).
- En cas d'échec de `createRoom`, le code `errcode` et le message `error` de Matrix sont écrits dans le journal (`error_log`, préfixe `[mod_matrix]`) : l'échec n'est plus silencieux.

## Développement

Cette version déployable ne contient que les fichiers nécessaires au fonctionnement (code, `vendor/` en mode production, langues, backup, icônes). Pour contribuer ou exécuter les tests, se référer à l'environnement de développement qui conserve `composer.json`, la suite de tests PHPUnit, la configuration Psalm et les conteneurs Docker fournis par l'upstream.
