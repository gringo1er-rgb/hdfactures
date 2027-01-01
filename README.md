# HDFactures — Factures PDF pour PrestaShop

**HDFactures** permet au commerçant de choisir ce qui apparaît sur les factures PDF de sa boutique. Il réunit dans un seul module la présentation des prix, les identifiants professionnels du client, le message laissé à la commande et un bandeau en bas de facture. Il permet aussi d’ajouter une mention d’exonération de TVA à une facture précise.

Le module agit sur le PDF généré par PrestaShop. Les prix de vente, les taxes calculées, les montants de la commande et le paiement restent inchangés.

## Aperçu de la configuration

![Réglages des factures PDF, du bandeau et des mentions d’exonération](docs/configuration.png)

*Capture de démonstration avec des données fictives.*

## Que peut-on afficher sur la facture ?

Dans le back-office, ouvre **Modules → Gestionnaire de modules → Factures PDF → Configurer**. Les réglages suivants sont indépendants.

| Réglage | Effet sur le PDF |
| --- | --- |
| Prix TTC | Affiche les lignes de produits et les sous-totaux toutes taxes comprises. Choisis **Non** pour retrouver la présentation standard de PrestaShop. Le récapitulatif reprend les montants HT, la TVA et le total TTC selon le régime de la facture. |
| Numéro de TVA du client | Affiche le numéro renseigné dans l’adresse de facturation. Pour une exonération enregistrée, le numéro conservé avec la facture est affiché même si ce réglage général est désactivé. |
| SIRET ou NIF | Pour un client professionnel, affiche en priorité le SIRET du compte client. À défaut, le module utilise l’identifiant fiscal de l’adresse de facturation s’il est renseigné. |
| Message client | Reprend le commentaire public laissé par le client lors de la commande, sous le texte de la facture et avant le bandeau. Il apparaît dès la génération du PDF, quel que soit le mode de paiement ou l’état du règlement. |
| Bandeau | Ajoute une image en bas de facture. Tu peux la prévisualiser, la remplacer ou la retirer depuis la configuration. |

### Exemple

Une cliente laisse le message « Merci de livrer à l’accueil » lors d’une commande par virement. Si l’affichage du commentaire est activé, la facture peut déjà présenter cette ligne avant l’encaissement.

> message client: Merci de livrer à l’accueil

Le bandeau de la boutique apparaît juste en dessous si une image a été importée.

## Ajouter une mention d’exonération de TVA

Le menu **Commandes → Exos de TVA** donne accès au formulaire pour une livraison hors France métropolitaine. La facture doit déjà avoir été émise sans TVA et l’adresse de facturation doit comporter le numéro de TVA du client.

1. Saisis l’identifiant de la commande et le numéro de facture en chiffres, sans préfixe.
2. Choisis le motif applicable à la livraison parmi les trois possibilités proposées par le module.
3. Pour une livraison intracommunautaire, renseigne également le numéro de TVA français du vendeur.
4. Confirme le motif fiscal, le justificatif d’expédition et, pour une livraison intracommunautaire, la validité du numéro de TVA du client. Enregistre le motif.
5. Télécharge à nouveau la facture pour vérifier la mention et les numéros affichés.

| Motif choisi | Référence affichée sur le PDF |
| --- | --- |
| Livraison intracommunautaire | Article 262 ter, I du CGI |
| Expédition vers un DROM | Article 294 du CGI |
| Exportation par le vendeur ou pour son compte | Article 262, I, 1° du CGI |

Le commerçant valide le régime fiscal. Le module contrôle la correspondance entre la commande, la facture et la destination, puis conserve le motif et les numéros de TVA pour cette facture uniquement. Une modification ultérieure du compte client ne change pas ces valeurs. Un motif déjà enregistré ne peut pas être remplacé depuis le formulaire.

## Installer le module

**Prérequis** · PrestaShop 9.2.0 ou supérieur, surcharges activées et extension PHP GD pour l’import d’images.

1. Si tu utilises les modules autonomes `invoicepresentation`, `invoicecustomercomment` ou `om_invoicebanner`, conserve tes réglages et ton image, puis désinstalle ces modules avant d’installer HDFactures.
2. Ouvre [la dernière version publiée](https://github.com/gringo1er-rgb/hdfactures/releases/latest) et télécharge le ZIP installable dans **Assets** ou consulte [les versions disponibles](https://github.com/gringo1er-rgb/hdfactures/releases).
3. Dans le gestionnaire de modules, choisis **Installer un module** et sélectionne le ZIP. Ouvre ensuite la configuration de **Factures PDF**.
4. Enregistre les options souhaitées. Pour le bandeau, clique sur **Choisir une image**, vérifie le nom du fichier et clique sur **Importer le bandeau**. Utilise de préférence une image horizontale au format JPEG ou PNG, de 5 Mo et 6 mégapixels maximum.
5. Génère une facture depuis une commande pour contrôler le résultat. Les PDF déjà téléchargés ou envoyés conservent leur contenu d’origine.
