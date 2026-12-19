# MagixCartpay - Panier & Commandes pour Magix CMS 4

[![Release](https://img.shields.io/github/release/magix-cms/Magixcartpay.svg)](https://github.com/magix-cms/Magixcartpay/releases/latest)
[![License](https://img.shields.io/github/license/magix-cms/Magixcartpay.svg)](LICENSE)
[![PHP Version](https://img.shields.io/badge/php-%3E%3D%208.2-blue.svg)](https://php.net/)
[![Magix CMS](https://img.shields.io/badge/Magix%20CMS-4.x-success.svg)](https://www.magix-cms.com/)

MagixCartpay est le moteur e-commerce léger et modulaire pour Magix CMS 4. Il gère la logique de panier, le calcul de la TVA, la transformation en commandes ou en devis, la conversion des devis depuis l'administration, et déclenche les extensions externes (paiement, livraison, facturation PDF via `MagixInvoice`).

## 🚀 Fonctionnalités principales

- **Panier Hybride Intelligent** : Le panier bascule automatiquement en "Demande de Devis" si un produit coûte 0 € (ou selon la configuration), et agit comme un "Panier d'Achat" standard sinon.
- **Conversion Devis → Commande (Admin)** : Transformation directe d'un devis en commande (`DEV-` vers `ORD-`) avec choix du moyen de paiement, du mode de retrait/livraison et du statut cible (`pending` ou `paid`).
  - En statut **`pending`** : envoi optionnel de l'e-mail de confirmation avec les instructions de paiement (case décochée par défaut).
  - En statut **`paid`** : confirmation immédiate et déclenchement du hook `actionOrderStatusUpdated` sans renvoyer d'instructions de virement (évite les doublons avec une facture PDF).
  - **Sécurité montant nul** : la conversion des devis d'un montant total de 0,00 € est bloquée dans l'interface, le contrôleur et la base de données.
- **Gestion des statuts étendue** : Prise en charge de `pending`, `paid`, `failed`, `shipped` et `canceled`.
- **Fusion de Panier (Cart Merging)** : Si un visiteur remplit son panier de manière anonyme puis se connecte à son compte, ses articles sont fusionnés avec son panier sauvegardé.
- **Calculateur JavaScript temps réel** : Mise à jour dynamique des totaux (TTC, HT, TVA) lorsqu'un transporteur est sélectionné.
- **Internationalisation Frontend** : Chaînes front traduites via les fichiers `.conf` (`fr.conf`, `en.conf`).
- **Nettoyage automatique** : Bouton d'administration pour purger les paniers abandonnés (vieux de plus de 7 jours).
- **Sécurité & Anti-Spam** : Protection Google reCAPTCHA v3, honeypot, protection contre les prix/quantités/frais de port négatifs et génération de références uniques (`random_int()`).

## 📦 Installation

1. Placez le dossier `Magixcartpay` dans le répertoire `plugins/`.
2. Installez le plugin depuis l'administration.
3. *Note : Il est fortement recommandé d'installer également `Magixaccount` pour profiter de la liaison des commandes aux comptes clients.*

## 🎨 Intégration sur le site (Frontend)

Vous devez ajouter différents éléments dans votre thème pour exploiter le panier.

### 1. Ajouter un produit au panier

Sur la page de détail d'un produit (ex: `skin/votre_theme/catalog/product.tpl`), ajoutez ce hook pour générer le bouton d'ajout au panier. Il pointera automatiquement vers l'ID du produit consulté.

```smarty
{hook name="displayProductAddToCart" id_product=$productData.id|default:0}
```

### 2. Le Widget Panier (En-tête)

Pour afficher le résumé du panier (Total et quantité) dans la navigation (ex: `skin/votre_theme/layout/header.tpl`) :

```smarty
{event name="displayHeaderCartWidget"}
```

### 3. Vente de Produits Numériques (Accès conditionnel)

Si vous vendez des vidéos privées ou des fichiers à télécharger, MagixCartpay vous permet de vérifier si le visiteur connecté possède le produit. Dans votre fichier `product.tpl` :

```smarty
{* Vérifie en base de données si l'utilisateur possède une commande 'payée' contenant ce produit *}
{has_purchased id_product=$productData.id|default:0 assign="user_owns_product"}

{if $user_owns_product}
    <div class="alert alert-success">
        <h5><i class="bi bi-unlock-fill"></i> Contenu débloqué</h5>
        {* Placez votre iframe Dailymotion privée ou lien de téléchargement ici *}
    </div>
{else}
    <div class="alert alert-secondary">
        <p>Achetez ce produit pour débloquer la vidéo explicative.</p>
        {hook name="displayProductAddToCart" id_product=$productData.id|default:0}
    </div>
{/if}
```

## 🛠️ Pour les Développeurs (Écosystème & Addons)

MagixCartpay délègue les moyens de paiement, la livraison et la facturation à des plugins externes de type `addon`.

### 1. Déclarer un addon lié à MagixCartpay

Ajoutez `type` et `plugin_targets` dans le `manifest.json` de votre plugin :

```json
{
  "name": "MagixShippingLocal",
  "type": "addon",
  "plugin_targets": {
    "Magixcartpay": 1
  }
}
```

### 2. Injecter un mode de livraison au Checkout

Dans la vue de votre module de livraison, injectez un bouton radio portant la classe `shipping-method-radio` et l'attribut `data-price` :

```smarty
<input type="radio" class="shipping-method-radio" name="shipping_method" value="local" data-price="15.00">
```

MagixCartpay intercepte automatiquement `data-price` via JavaScript, calcule la TVA sur la livraison et met à jour le Total TTC en temps réel.

### 3. Hooks & Filtres disponibles

| Type | Nom du hook | Paramètres transmis | Usage typique |
|---|---|---|---|
| Filtre PHP | `actionOrderStatusUpdated` | `order_ref`, `status`, et selon le contexte `is_admin`, `payment_method`, `is_conversion` | Génération/envoi de facture PDF (ex. `MagixInvoice` sur `status === 'paid'`) |
| Filtre PHP | `actionQuotationConverted` | `id_order`, `old_ref`, `order_ref`, `status`, `payment_method`, `shipping_method`, `is_admin` | Traitements spécifiques après conversion d'un devis en commande |
| Hook Smarty (e-mail) | `displayCartPaymentInstructions` | `payment_method`, `reference` | Injecter les instructions de paiement d'une passerelle externe dans `emails/order_confirmation.tpl` |

---

## 📄 Licence

Ce projet est sous licence **GPLv3**. Voir le fichier [LICENSE](LICENSE) pour plus de détails.
Copyright (C) 2008 - 2026 Gerits Aurelien (Magix CMS)
