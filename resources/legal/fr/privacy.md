# Politique de confidentialité

_Dernière mise à jour : 6 décembre 2026_

Cette page explique quelles données Cryptor traite, pourquoi, et combien de temps elles sont conservées. Responsable du traitement : {publisher} ({contact}).

## 1. Données traitées

**Compte**

- nom, adresse e-mail, mot de passe (enregistré sous forme hachée, jamais en clair), langue choisie ;
- date d'acceptation des conditions d'utilisation.

**Clés et signatures**

- clés publiques et certificats ; clés privées, **chiffrées** sur le serveur ;
- documents que vous signez, leurs empreintes (SHA-256...) et les fichiers de signature ;
- motif, lieu et coordonnées que vous choisissez d'indiquer lors d'une signature ;
- adresse IP et navigateur utilisés lors de la signature, conservés comme élément de preuve.

**Vérifications**

- pour chaque vérification : empreinte du document, résultat, date, adresse IP et navigateur du vérificateur ;
- lors d'une vérification publique, **le document lui-même n'est pas conservé** : seule son empreinte est enregistrée.

## 2. Finalités

Ces données servent uniquement à fournir le service (créer et protéger votre compte, signer, vérifier), à conserver la preuve des signatures et des vérifications, à assurer la sécurité de la plateforme (prévention des abus, journalisation) et à vous envoyer les e-mails nécessaires au compte (confirmation d'adresse, réinitialisation du mot de passe).

Aucune donnée n'est vendue, ni utilisée à des fins publicitaires ou de profilage.

## 3. Durées de conservation

- **Compte** : jusqu'à sa suppression.
- **Documents signés** : jusqu'à la fin de la durée choisie lors de la signature, ou jusqu'à la suppression de la signature ou du compte.
- **Vérifications publiques** : {retention} jours, puis suppression automatique.
- **Journal des signatures** (signature, révocation, suppression) : conservé comme élément de preuve, y compris après la suppression d'une signature.
- **Révocations de certificats** : conservées sans limite de durée, pour que la liste de révocation reste fiable.

## 4. Destinataires

Les données sont accessibles uniquement à l'éditeur, pour le fonctionnement du service, et à l'hébergeur ({hosting}), qui les stocke. Si un service d'horodatage externe est activé, seule une empreinte de la signature lui est transmise, jamais le document.

Une personne qui vérifie un document que vous avez signé voit le nom associé à votre compte, la date de signature et l'état du certificat.

## 5. Cookies

Cryptor n'utilise **que des cookies nécessaires à son fonctionnement** : session de connexion, protection contre la falsification de requêtes (XSRF-TOKEN), langue et thème d'affichage. Aucun cookie publicitaire ni de mesure d'audience n'est déposé.

## 6. Sécurité

Les mots de passe sont hachés, les clés privées chiffrées, les échanges protégés par HTTPS, et l'accès à chaque ressource est réservé à son propriétaire. Aucun système n'étant infaillible, la sécurité absolue des données ne peut toutefois pas être garantie.

## 7. Vos droits

Vous pouvez consulter et corriger vos informations depuis vos paramètres, et supprimer votre compte à tout moment. Pour toute autre demande (accès, rectification, effacement, opposition, portabilité), écrivez à {contact}. Vous pouvez également saisir l'autorité de protection des données compétente dans votre pays.
