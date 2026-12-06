# Conditions d'utilisation

_Dernière mise à jour : 6 décembre 2026_

## 1. Objet

Cryptor est une plateforme qui permet de générer des paires de clés, de signer électroniquement des documents et de vérifier ces signatures. Les présentes conditions encadrent l'utilisation du service par toute personne qui crée un compte ou qui vérifie un document. Créer un compte vaut acceptation de ces conditions.

Cryptor est un projet développé et mis à disposition par {publisher}, sans prétention à remplacer un service professionnel de signature électronique.

## 2. Nature des signatures produites

Les signatures produites par Cryptor sont des **signatures électroniques simples**, fondées sur des standards cryptographiques reconnus (certificats X.509, signatures CMS / PKCS#7, empreintes SHA-256).

- Cryptor **n'est pas un prestataire de services de confiance qualifié**, au sens du règlement européen eIDAS (n° 910/2014) ni d'aucune réglementation équivalente. Il ne délivre ni signature électronique qualifiée, ni certificat qualifié, ni horodatage qualifié.
- L'autorité de certification interne de Cryptor **n'est reconnue par aucun organisme officiel**. Elle atteste seulement qu'un certificat a été émis par la plateforme pour une clé enregistrée sur un compte.
- **L'identité des utilisateurs n'est pas vérifiée** : seule l'adresse e-mail est confirmée. Le nom affiché dans un certificat est celui déclaré par le titulaire du compte.
- La date de signature est, par défaut, celle de l'horloge du serveur ; elle ne constitue pas un horodatage certifié par un tiers.

La **valeur juridique** d'une signature électronique dépend du droit applicable, de la nature du document et de l'appréciation des juridictions compétentes. Il appartient à chaque utilisateur de s'assurer que ce type de signature convient à l'usage qu'il en fait. Pour un acte pour lequel la loi exige une forme particulière (acte authentique, signature qualifiée, mention manuscrite...), Cryptor ne doit pas être utilisé seul.

## 3. Résultat d'une vérification

Le résultat d'une vérification est un **constat technique** : il indique si le document correspond à la signature, si le certificat a été émis par la plateforme et s'il a été révoqué, à la date de la vérification. Il ne constitue ni un avis juridique, ni une attestation de l'identité du signataire, ni une preuve de son consentement.

## 4. Obligations de l'utilisateur

L'utilisateur s'engage à :

- fournir des informations exactes et ne pas usurper l'identité d'une autre personne ;
- garder secrets son mot de passe et ses sauvegardes de clés (fichiers .p12 et leurs phrases secrètes), et révoquer sans délai une clé perdue ou compromise ;
- ne signer et ne déposer que des documents qu'il a le droit d'utiliser, et dont le contenu est licite ;
- ne pas tenter de perturber le service, d'en contourner les protections ou d'accéder aux données d'autres utilisateurs.

Tout acte accompli avec la clé d'un utilisateur est réputé accompli par lui, sauf s'il a révoqué cette clé auparavant.

## 5. Disponibilité et conservation des données

Le service est fourni **« en l'état »**, sans garantie de disponibilité, de continuité ou d'absence d'erreur. Il peut être interrompu, modifié ou arrêté à tout moment, notamment pour maintenance.

Les documents déposés peuvent être supprimés à l'expiration de la durée choisie lors de la signature, à la suppression du compte, ou en cas d'incident. **Cryptor n'est pas un service d'archivage** : conservez toujours vos propres copies des documents signés et de leurs fichiers de signature (.p7s).

## 6. Responsabilité

Dans toute la mesure permise par la loi applicable, l'éditeur ne pourra être tenu responsable :

- de l'usage fait des signatures, ni de leur reconnaissance ou de leur refus par un tiers, une administration ou une juridiction ;
- des conséquences d'une perte, d'un vol ou d'une divulgation des identifiants ou des clés d'un utilisateur ;
- des pertes de données, des interruptions de service, ou des dommages indirects (perte de chance, de chiffre d'affaires, de contrat...) ;
- du contenu des documents signés ou vérifiés, qui relève de la seule responsabilité de leurs auteurs.

Rien dans ces conditions n'exclut une responsabilité qui ne peut légalement être exclue.

## 7. Suspension et suppression du compte

L'utilisateur peut supprimer son compte à tout moment depuis ses paramètres. Ses clés sont alors révoquées : ses signatures ne sont plus confirmées par la plateforme.

L'éditeur peut suspendre ou supprimer un compte en cas de manquement à ces conditions, d'usage frauduleux ou de risque pour la sécurité du service.

## 8. Modification des conditions

Ces conditions peuvent évoluer. La version en vigueur est celle publiée sur cette page ; la date de dernière mise à jour figure en tête.

## 9. Contact

Pour toute question : {contact}.
