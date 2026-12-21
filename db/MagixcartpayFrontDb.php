<?php
/*
# Copyright (C) 2008 - 2026 Gerits Aurelien (Magix CMS).
# License GPLv3
*/

declare(strict_types=1);

namespace Plugins\Magixcartpay\db;

use App\Frontend\Db\BaseDb;
use App\Component\Hook\HookManager;
use Magepattern\Component\Database\QueryBuilder;
use App\Component\Routing\UrlTool;

class MagixcartpayFrontDb extends BaseDb
{
    /**
     * Récupère la configuration globale du e-commerce (Prix TTC/HT, Virements, etc.)
     */
    public function getCartConfig(): array
    {
        $qb = new QueryBuilder();
        $qb->select('*')->from('mc_magixcartpay_config')->limit(1);
        $res = $this->executeRow($qb);

        return $res ?: [
            'quotation_enabled' => 1,
            'order_enabled'     => 0,
            'price_display'     => 'ttc',
            'bank_wire'         => 0
        ];
    }

    /**
     * Récupère l'historique des commandes d'un client connecté (pour l'espace membre)
     */
    public function getOrdersByAccount(int $idAccount): array
    {
        $qb = new QueryBuilder();
        $qb->select(['id_order', 'reference', 'type_doc', 'status', 'total_ttc', 'date_add', 'payment_method'])
            ->from('mc_magixcartpay_order')
            ->where('id_account = :id', ['id' => $idAccount])
            ->orderBy('date_add', 'DESC');

        return $this->executeAll($qb) ?: [];
    }

    /**
     * Récupère le détail complet d'une commande passée (Lignes + Adresses)
     */
    public function getOrderDetails(int $idOrder, ?int $idAccount = null): array
    {
        $qb = new QueryBuilder();
        $qb->select('*')->from('mc_magixcartpay_order');

        if ($idAccount !== null) {
            $qb->where('id_order = :id AND id_account = :account', ['id' => $idOrder, 'account' => $idAccount]);
        } else {
            $qb->where('id_order = :id', ['id' => $idOrder]);
        }

        $order = $this->executeRow($qb);

        if (!$order) {
            return [];
        }

        // Lignes du panier
        $qbItems = new QueryBuilder();
        $qbItems->select('*')->from('mc_magixcartpay_order_item')->where('id_order = :id', ['id' => $idOrder]);
        $order['items'] = $this->executeAll($qbItems) ?: [];

        // Adresse de facturation
        $qbAddress = new QueryBuilder();
        $qbAddress->select('*')->from('mc_magixcartpay_order_address')
            ->where('id_order = :id AND type_address = "billing"', ['id' => $idOrder])->limit(1);
        $order['billing_address'] = $this->executeRow($qbAddress) ?: [];

        // Adresse de livraison
        $qbShipping = new QueryBuilder();
        $qbShipping->select('*')->from('mc_magixcartpay_order_address')
            ->where('id_order = :id AND type_address = "shipping"', ['id' => $idOrder])->limit(1);
        $order['shipping_address'] = $this->executeRow($qbShipping) ?: [];

        return $order;
    }

    /**
     * Récupère les informations du profil client via Magixaccount (pré-remplissage)
     */
    public function getAccountProfile(int $idAccount): array
    {
        try {
            $qb = new QueryBuilder();
            $qb->select('a.email, a.firstname, a.lastname, p.company, p.phone')
                ->from('mc_account', 'a')
                ->leftJoin('mc_account_profile', 'p', 'a.id_account = p.id_account')
                ->where('a.id_account = :id', ['id' => $idAccount])
                ->limit(1);

            return $this->executeRow($qb) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Vérifie si un client a acheté un produit spécifique et si la commande est payée.
     */
    public function hasPurchasedProduct(int $idAccount, int $idProduct): bool
    {
        $qb = new QueryBuilder();
        $qb->select('o.id_order')
            ->from('mc_magixcartpay_order', 'o')
            ->join('mc_magixcartpay_order_item', 'i', 'o.id_order = i.id_order')
            ->where('o.id_account = :id_account AND i.id_product = :id_product AND o.status = "paid"', [
                'id_account' => $idAccount,
                'id_product' => $idProduct
            ])
            ->limit(1);

        $result = $this->executeRow($qb);

        return !empty($result);
    }

    /**
     * Met à jour le statut d'une commande (appelé par les passerelles externes comme MagixStripe)
     */
    public function updateOrderStatus(string $orderRef, string $status, string $paymentMethod = ''): bool
    {
        $qb = new QueryBuilder();
        $dataToUpdate = [
            'status'   => $status,
            'date_upd' => date('Y-m-d H:i:s')
        ];

        if ($paymentMethod !== '') {
            $dataToUpdate['payment_method'] = $paymentMethod;
        }

        $qb->update('mc_magixcartpay_order', $dataToUpdate)
            ->where('reference = :ref', ['ref' => $orderRef]);

        $result = $this->executeUpdate($qb) !== false;

        if ($result) {
            HookManager::triggerFilter('actionOrderStatusUpdated', true, [
                'order_ref'      => $orderRef,
                'status'         => $status,
                'payment_method' => $paymentMethod
            ]);
        }

        return $result;
    }

    /**
     * Récupère la liste des plugins actifs qui ciblent Magixcartpay (Addons de paiement/livraison)
     */
    public function getActiveAddonsForCart(): array
    {
        $qb = new QueryBuilder();
        $qb->select('p.name')
            ->from('mc_plugins_module', 'pm')
            ->join('mc_plugins', 'p', 'pm.plugin_name = p.name')
            ->where('pm.module_name = "magixcartpay" AND pm.active = 1');

        $addons = $this->executeAll($qb);

        $activeAddons = [];
        if ($addons) {
            foreach ($addons as $addon) {
                $activeAddons[] = $addon['name'];
            }
        }

        return $activeAddons;
    }

    /**
     * Récupère une commande via sa référence unique (utilisé par les modules de paiement)
     */
    public function getOrderByRef(string $reference): array|false
    {
        $qb = new QueryBuilder();
        $qb->select('*')
            ->from('mc_magixcartpay_order')
            ->where('reference = :ref', ['ref' => $reference])
            ->limit(1);

        return $this->executeRow($qb);
    }
    /**
     * Récupère en une seule requête la liste unique des produits achetés (commandes payées)
     * avec leur URL complète (UrlTool) et leur miniature par défaut.
     */
    public function getPurchasedProductsByAccount(
        int $idAccount,
        int $idLang,
        string $isoLang = 'fr',
        string $baseUrl = ''
    ): array {
        $qb = new QueryBuilder();
        $qb->select([
            'oi.id_product',
            'oi.product_reference',
            'oi.product_name',
            'o.reference AS order_reference',
            'o.date_add AS purchase_date',
            'p.id_product AS catalog_id_product',
            'pc.name_p',
            'pc.url_p',
            'def_cat.id_cat AS default_id_cat',
            'def_cat_c.url_cat AS default_url_cat',
            'img.name_img'
        ])
            ->from('mc_magixcartpay_order', 'o')
            ->join('mc_magixcartpay_order_item', 'oi', 'o.id_order = oi.id_order')
            ->leftJoin('mc_catalog_product', 'p', 'oi.id_product = p.id_product')
            ->leftJoin('mc_catalog_product_content', 'pc', 'p.id_product = pc.id_product AND pc.id_lang = ' . (int)$idLang)
            ->leftJoin('mc_catalog', 'def_link', 'p.id_product = def_link.id_product AND def_link.default_c = 1')
            ->leftJoin('mc_catalog_cat', 'def_cat', 'def_link.id_cat = def_cat.id_cat')
            ->leftJoin('mc_catalog_cat_content', 'def_cat_c', 'def_cat.id_cat = def_cat_c.id_cat AND def_cat_c.id_lang = ' . (int)$idLang)
            ->leftJoin('mc_catalog_product_img', 'img', 'p.id_product = img.id_product AND img.default_img = 1')
            ->where('o.id_account = :id_account AND o.status = :status', [
                'id_account' => $idAccount,
                'status'     => 'paid'
            ])
            ->orderBy('o.date_add', 'DESC');

        $rows = $this->executeAll($qb) ?: [];
        if (empty($rows)) {
            return [];
        }

        $urlTool = new UrlTool();
        $iso = strtolower($isoLang !== '' ? $isoLang : 'fr');
        $cleanBaseUrl = rtrim($baseUrl, '/');
        $products = [];

        foreach ($rows as $row) {
            $idProduct = (int)($row['id_product'] ?? 0);
            if ($idProduct <= 0 || isset($products[$idProduct])) {
                continue;
            }

            // URL complète via UrlTool uniquement si le produit existe encore dans le catalogue
            $productUrl = '';
            if (!empty($row['catalog_id_product']) && !empty($row['url_p'])) {
                $urlParams = [
                    'type' => 'product',
                    'id'   => $idProduct,
                    'url'  => (string)$row['url_p'],
                    'iso'  => $iso
                ];

                if (!empty($row['default_id_cat']) && !empty($row['default_url_cat'])) {
                    $urlParams['id_category']  = (int)$row['default_id_cat'];
                    $urlParams['url_category'] = (string)$row['default_url_cat'];
                }

                $builtUrl = (string)$urlTool->buildUrl($urlParams);
                if ($builtUrl !== '' && $cleanBaseUrl !== '' && !preg_match('#^https?://#i', $builtUrl)) {
                    $builtUrl = $cleanBaseUrl . '/' . ltrim($builtUrl, '/');
                }
                $productUrl = $builtUrl;
            }

            // Miniature produit identique à CartService::getFullCartDetails()
            $imageUrl = !empty($row['name_img'])
                ? '/upload/product/' . $idProduct . '/s_' . $row['name_img']
                : null;

            $products[$idProduct] = [
                'id_product'      => $idProduct,
                'reference'       => (string)($row['product_reference'] ?? ''),
                'name'            => (string)(!empty($row['name_p']) ? $row['name_p'] : ($row['product_name'] ?? ('Produit #' . $idProduct))),
                'order_reference' => (string)($row['order_reference'] ?? ''),
                'purchase_date'   => (string)($row['purchase_date'] ?? ''),
                'url'             => $productUrl,
                'img'             => $imageUrl
            ];
        }

        return array_values($products);
    }
}