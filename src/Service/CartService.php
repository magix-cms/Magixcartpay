<?php
declare(strict_types=1);

namespace Plugins\Magixcartpay\src\Service;

use Magepattern\Component\Database\QueryBuilder;
use App\Frontend\Db\BaseDb;
use App\Frontend\Db\SettingDb;
use Magepattern\Component\HTTP\Session;
use App\Component\Routing\UrlTool;
use Magepattern\Component\Tool\SmartyTool;

class CartService extends BaseDb
{
    private Session $sessionManager;
    private string $sessionId;
    private ?int $idAccount = null;

    public function __construct()
    {
        $this->sessionManager = new Session(true, 'magix_sess_id');
        $this->sessionManager->start();
        $this->sessionId = session_id() ?: '';

        $id = $this->sessionManager->get('id_account');
        if (!empty($id)) {
            $this->idAccount = (int)$id;
        }
    }

    /**
     * Récupère le panier actif courant et gère la fusion lors de la connexion.
     * Ne crée un panier en base que si $createIfMissing = true (appelé uniquement par addItem).
     */
    public function getCurrentCart(bool $createIfMissing = false): ?array
    {
        $sessionCartId = (int)$this->sessionManager->get('cart_id');

        if ($this->idAccount !== null) {
            // 1. Cherche le panier sauvegardé du compte
            $qbSaved = new QueryBuilder();
            $qbSaved->select('*')->from('mc_magixcartpay_cart')
                ->where('id_account = :id', ['id' => $this->idAccount])
                ->orderBy('date_upd', 'DESC')->limit(1);
            $savedCart = $this->executeRow($qbSaved);

            // 2. Cherche un potentiel panier anonyme fraîchement rempli
            $anonCart = null;
            if ($sessionCartId > 0) {
                $qbAnon = new QueryBuilder();
                $qbAnon->select('*')->from('mc_magixcartpay_cart')
                    ->where('id_cart = :id AND id_account IS NULL', ['id' => $sessionCartId]);
                $anonCart = $this->executeRow($qbAnon);
            }

            // 3. Logique de fusion (Cart Merge)
            if ($savedCart && $anonCart) {
                if ((int)$savedCart['id_cart'] !== (int)$anonCart['id_cart']) {
                    $this->mergeCartItems((int)$anonCart['id_cart'], (int)$savedCart['id_cart']);

                    $qbDel = new QueryBuilder();
                    $qbDel->delete('mc_magixcartpay_cart')->where('id_cart = :id', ['id' => $anonCart['id_cart']]);
                    $this->executeDelete($qbDel);
                }
                $this->sessionManager->set('cart_id', (int)$savedCart['id_cart']);
                return $savedCart;

            } elseif (!$savedCart && $anonCart) {
                $this->linkCartToAccount((int)$anonCart['id_cart'], $this->idAccount);
                $anonCart['id_account'] = $this->idAccount;
                return $anonCart;

            } elseif ($savedCart && !$anonCart) {
                $this->sessionManager->set('cart_id', (int)$savedCart['id_cart']);
                return $savedCart;
            }
        } else {
            // 4. Client visiteur (non connecté)
            if ($sessionCartId > 0) {
                $qb = new QueryBuilder();
                $qb->select('*')->from('mc_magixcartpay_cart')
                    ->where('id_cart = :id AND id_account IS NULL', ['id' => $sessionCartId]);
                $cart = $this->executeRow($qb);
                if ($cart) {
                    return $cart;
                }
            }

            // Fallback de sécurité via session PHP native
            if ($this->sessionId !== '') {
                $qbFall = new QueryBuilder();
                $qbFall->select('*')->from('mc_magixcartpay_cart')
                    ->where('session_id = :sess AND id_account IS NULL', ['sess' => $this->sessionId])
                    ->orderBy('date_upd', 'DESC')->limit(1);
                $cartFall = $this->executeRow($qbFall);

                if ($cartFall) {
                    $this->sessionManager->set('cart_id', (int)$cartFall['id_cart']);
                    return $cartFall;
                }
            }
        }

        // 5. En lecture seule, aucun INSERT en base (évite les paniers fantômes des robots/visiteurs)
        if (!$createIfMissing) {
            return null;
        }

        $idCart = $this->createCart();
        $this->sessionManager->set('cart_id', $idCart);
        return $this->getCartById($idCart) ?: null;
    }

    /**
     * Transfère les articles d'un panier à un autre, en gérant les doublons
     */
    private function mergeCartItems(int $fromCartId, int $toCartId): void
    {
        $qb = new QueryBuilder();
        $qb->select('*')->from('mc_magixcartpay_cart_item')->where('id_cart = :id', ['id' => $fromCartId]);
        $itemsToMerge = $this->executeAll($qb) ?: [];

        foreach ($itemsToMerge as $item) {
            $qbCheck = new QueryBuilder();
            $qbCheck->select('*')->from('mc_magixcartpay_cart_item')
                ->where('id_cart = :id_cart AND id_product = :id_product', [
                    'id_cart'    => $toCartId,
                    'id_product' => $item['id_product']
                ]);
            $existing = $this->executeRow($qbCheck);

            if ($existing) {
                $newQty = (int)$existing['quantity'] + (int)$item['quantity'];

                $qbUpd = new QueryBuilder();
                $qbUpd->update('mc_magixcartpay_cart_item', ['quantity' => $newQty])
                    ->where('id_item = :id', ['id' => $existing['id_item']]);
                $this->executeUpdate($qbUpd);

                $qbDel = new QueryBuilder();
                $qbDel->delete('mc_magixcartpay_cart_item')->where('id_item = :id', ['id' => $item['id_item']]);
                $this->executeDelete($qbDel);
            } else {
                $qbUpd = new QueryBuilder();
                $qbUpd->update('mc_magixcartpay_cart_item', ['id_cart' => $toCartId])
                    ->where('id_item = :id', ['id' => $item['id_item']]);
                $this->executeUpdate($qbUpd);
            }
        }

        $this->touchCart($toCartId);
    }

    private function createCart(): int
    {
        // Nettoyage automatique léger (1 % des créations) des paniers fantômes (> 24 h) et anonymes (> 30 j)
        if (random_int(1, 100) === 1) {
            $this->purgeExpiredCarts(24, 30);
        }

        $qb = new QueryBuilder();
        $data = [
            'session_id' => $this->sessionId,
            'id_account' => $this->idAccount,
            'date_add'   => date('Y-m-d H:i:s'),
            'date_upd'   => date('Y-m-d H:i:s')
        ];
        $qb->insert('mc_magixcartpay_cart', $data);
        $this->executeInsert($qb);
        return (int)$this->getLastInsertId();
    }

    /**
     * Purge silencieuse (best-effort) des paniers fantômes vides et anonymes expirés
     */
    private function purgeExpiredCarts(int $emptyHours = 24, int $anonDays = 30): void
    {
        try {
            $emptyCutoff = date('Y-m-d H:i:s', strtotime("-{$emptyHours} hours"));
            $anonCutoff  = date('Y-m-d H:i:s', strtotime("-{$anonDays} days"));

            $qbGhost = new QueryBuilder();
            $qbGhost->delete('mc_magixcartpay_cart')
                ->where(
                    'date_upd < :cutoff AND NOT EXISTS (SELECT 1 FROM mc_magixcartpay_cart_item ci WHERE ci.id_cart = mc_magixcartpay_cart.id_cart)',
                    ['cutoff' => $emptyCutoff]
                );
            $this->executeDelete($qbGhost);

            $qbAnon = new QueryBuilder();
            $qbAnon->delete('mc_magixcartpay_cart')
                ->where('id_account IS NULL AND date_upd < :cutoff', ['cutoff' => $anonCutoff]);
            $this->executeDelete($qbAnon);
        } catch (\Throwable $e) {
            // Ne bloque jamais la création du panier courant
        }
    }

    private function linkCartToAccount(int $idCart, int $idAccount): void
    {
        $qb = new QueryBuilder();
        $qb->update('mc_magixcartpay_cart', [
            'id_account' => $idAccount,
            'date_upd'   => date('Y-m-d H:i:s')
        ])->where('id_cart = :id', ['id' => $idCart]);
        $this->executeUpdate($qb);
    }

    /**
     * Ajoute un produit au panier (seule méthode autorisée à créer une ligne mc_magixcartpay_cart)
     */
    public function addItem(int $idProduct, int $quantity = 1): bool
    {
        if ($quantity <= 0) return false;

        $cart = $this->getCurrentCart(true);
        if (empty($cart['id_cart'])) return false;
        $idCart = (int)$cart['id_cart'];

        $qb = new QueryBuilder();
        $qb->select('*')
            ->from('mc_magixcartpay_cart_item')
            ->where('id_cart = :id_cart AND id_product = :id_product', [
                'id_cart'    => $idCart,
                'id_product' => $idProduct
            ]);

        $existingItem = $this->executeRow($qb);

        if ($existingItem) {
            $newQuantity = (int)$existingItem['quantity'] + $quantity;
            $qbUpdate = new QueryBuilder();
            $qbUpdate->update('mc_magixcartpay_cart_item', ['quantity' => $newQuantity])
                ->where('id_item = :id_item', ['id_item' => $existingItem['id_item']]);
            $this->executeUpdate($qbUpdate);
        } else {
            $qbInsert = new QueryBuilder();
            $qbInsert->insert('mc_magixcartpay_cart_item', [
                'id_cart'    => $idCart,
                'id_product' => $idProduct,
                'quantity'   => $quantity,
                'date_add'   => date('Y-m-d H:i:s')
            ]);
            $this->executeInsert($qbInsert);
        }

        $this->touchCart($idCart);
        return true;
    }

    /**
     * Met à jour la quantité d'un article spécifique (depuis la page panier)
     */
    public function updateItemQuantity(int $idItem, int $quantity): bool
    {
        $cart = $this->getCurrentCart(false);
        if (empty($cart['id_cart'])) return false;
        $idCart = (int)$cart['id_cart'];

        if ($quantity <= 0) {
            return $this->removeItem($idItem);
        }

        $qb = new QueryBuilder();
        $qb->update('mc_magixcartpay_cart_item', ['quantity' => $quantity])
            ->where('id_item = :id_item AND id_cart = :id_cart', [
                'id_item' => $idItem,
                'id_cart' => $idCart
            ]);

        if ($this->executeUpdate($qb) !== false) {
            $this->touchCart($idCart);
            return true;
        }
        return false;
    }

    /**
     * Supprime un article du panier
     */
    public function removeItem(int $idItem): bool
    {
        $cart = $this->getCurrentCart(false);
        if (empty($cart['id_cart'])) return false;
        $idCart = (int)$cart['id_cart'];

        $qb = new QueryBuilder();
        $qb->delete('mc_magixcartpay_cart_item')
            ->where('id_item = :id_item AND id_cart = :id_cart', [
                'id_item' => $idItem,
                'id_cart' => $idCart
            ]);

        if ($this->executeDelete($qb) !== false) {
            $this->touchCart($idCart);
            return true;
        }
        return false;
    }

    private function touchCart(int $idCart): void
    {
        $qb = new QueryBuilder();
        $qb->update('mc_magixcartpay_cart', ['date_upd' => date('Y-m-d H:i:s')])
            ->where('id_cart = :id', ['id' => $idCart]);
        $this->executeUpdate($qb);
    }

    private function getCartById(int $idCart): array
    {
        $qb = new QueryBuilder();
        $qb->select('*')->from('mc_magixcartpay_cart')->where('id_cart = :id', ['id' => $idCart]);
        return $this->executeRow($qb) ?: [];
    }

    /**
     * Récupère le panier complet pour l'affichage (Jointures avec le catalogue)
     */
    public function getFullCartDetails(int $idLang, string $isoLang = ''): array
    {
        $cart = $this->getCurrentCart(false);
        if (empty($cart['id_cart'])) {
            return [
                'cart_id'    => 0,
                'session_id' => $this->sessionId,
                'id_account' => $this->idAccount,
                'date_upd'   => null,
                'items'      => [],
                'summary'    => [
                    'items_count' => 0,
                    'tax_rate'    => 21.00,
                    'total_ht'    => 0.0,
                    'total_tax'   => 0.0,
                    'total_ttc'   => 0.0
                ]
            ];
        }

        $idCart = (int)$cart['id_cart'];

        if ($isoLang === '') {
            $view = SmartyTool::getInstance('front');
            $langVars = $view->getTemplateVars('current_lang');
            $isoLang = strtolower((string)($langVars['iso_lang'] ?? 'fr'));
        }

        $qb = new QueryBuilder();
        $qb->select([
            'ci.id_item', 'ci.quantity', 'ci.date_add',
            'p.id_product', 'p.reference_p', 'p.price_p', 'p.price_promo_p',
            'pc.name_p', 'pc.url_p',
            'def_cat.id_cat AS default_id_cat',
            'def_cat_c.url_cat AS default_url_cat',
            'i.name_img'
        ])
            ->from('mc_magixcartpay_cart_item', 'ci')
            ->join('mc_catalog_product', 'p', 'ci.id_product = p.id_product')
            ->join('mc_catalog_product_content', 'pc', 'p.id_product = pc.id_product AND pc.id_lang = ' . (int)$idLang)
            ->leftJoin('mc_catalog', 'def_link', 'p.id_product = def_link.id_product AND def_link.default_c = 1')
            ->leftJoin('mc_catalog_cat', 'def_cat', 'def_link.id_cat = def_cat.id_cat')
            ->leftJoin('mc_catalog_cat_content', 'def_cat_c', 'def_cat.id_cat = def_cat_c.id_cat AND def_cat_c.id_lang = ' . (int)$idLang)
            ->leftJoin('mc_catalog_product_img', 'i', 'p.id_product = i.id_product AND i.default_img = 1')
            ->where('ci.id_cart = :id_cart', ['id_cart' => $idCart])
            ->orderBy('ci.date_add', 'ASC');

        $rawItems = $this->executeAll($qb) ?: [];

        $settingDb = new SettingDb();
        $siteSettings = $settingDb->fetchAllSettings();

        $taxRate = 21.00;
        if (isset($siteSettings['vat_rate']['value']) && is_numeric($siteSettings['vat_rate']['value'])) {
            $taxRate = (float)$siteSettings['vat_rate']['value'];
        }

        $urlTool = new UrlTool();
        $items = [];
        $totalHt = 0.0;
        $totalItemsCount = 0;

        foreach ($rawItems as $row) {
            // CORRECTION DE SÉCURITÉ : La quantité doit être d'au moins 1
            $qty = max(1, (int)$row['quantity']);

            // CORRECTION DE SÉCURITÉ (P3) : Valeur absolue pour rejeter les montants négatifs
            $priceBaseHt = abs((float)$row['price_p']);
            $pricePromoHt = isset($row['price_promo_p']) ? abs((float)$row['price_promo_p']) : 0.0;

            $finalPriceHt = ($pricePromoHt > 0) ? $pricePromoHt : $priceBaseHt;
            $lineTotalHt = $finalPriceHt * $qty;

            $totalHt += $lineTotalHt;
            $totalItemsCount += $qty;

            $imageUrl = null;
            if (!empty($row['name_img'])) {
                $imageUrl = '/upload/product/' . $row['id_product'] . '/s_' . $row['name_img'];
            }

            // Construction de l'URL officielle via UrlTool du core
            $urlParams = [
                'type' => 'product',
                'id'   => (int)$row['id_product'],
                'url'  => (string)($row['url_p'] ?? ''),
                'iso'  => $isoLang
            ];

            // On ne passe id_category et url_category que s'ils sont renseignés (évite /catalog/-/)
            if (!empty($row['default_id_cat']) && !empty($row['default_url_cat'])) {
                $urlParams['id_category']  = (int)$row['default_id_cat'];
                $urlParams['url_category'] = (string)$row['default_url_cat'];
            }

            $items[] = [
                'id_item'        => $row['id_item'],
                'id_product'     => $row['id_product'],
                'reference'      => $row['reference_p'],
                'name'           => $row['name_p'],
                'url'            => $urlTool->buildUrl($urlParams),
                'image_url'      => $imageUrl,
                'quantity'       => $qty,
                'unit_price'     => $finalPriceHt,
                'original_price' => $priceBaseHt,
                'is_promo'       => ($pricePromoHt > 0),
                'total_price'    => $lineTotalHt
            ];
        }

        $totalTax = $totalHt * ($taxRate / 100);
        $totalTtc = $totalHt + $totalTax;

        return [
            'cart_id'    => $idCart,
            'session_id' => $cart['session_id'],
            'id_account' => $cart['id_account'],
            'date_upd'   => $cart['date_upd'],
            'items'      => $items,
            'summary'    => [
                'items_count' => $totalItemsCount,
                'tax_rate'    => $taxRate,
                'total_ht'    => round($totalHt, 2),
                'total_tax'   => round($totalTax, 2),
                'total_ttc'   => round($totalTtc, 2)
            ]
        ];
    }
}
