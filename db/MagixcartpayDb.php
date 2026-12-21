<?php
declare(strict_types=1);

namespace Plugins\Magixcartpay\db;

use App\Backend\Db\BaseDb;
use App\Component\Hook\HookManager;
use Magepattern\Component\Database\QueryBuilder;
use Magepattern\Component\Tool\DateTool;

class MagixcartpayDb extends BaseDb
{
    /**
     * Récupère la configuration du plugin
     */
    public function getConfig(): array
    {
        $qb = new QueryBuilder();
        $qb->select('*')->from('mc_magixcartpay_config')->limit(1);$res = $this->executeRow($qb);

        return $res ?: [];
    }

    /**
     * Récupère les paramètres globaux du site (SMTP, thème, mail_sender) côté backend
     */
    public function getSiteSettings(): array
    {
        $qb = new QueryBuilder();
        $qb->select('*')->from('mc_setting');$rows = $this->executeAll($qb) ?: [];

        $settings = [];
        foreach ($rows as $row) {$key = $row['name'] ?? $row['name_setting'] ?? null;
            if ($key !== null) {
                $settings[$key] = ['value' => $row['value'] ?? $row['value_setting'] ?? null];
            }
        }

        return $settings;
    }

    /**
     * Sauvegarde la configuration
     */
    public function saveConfig(array $data): bool
    {
        $config = $this->getConfig();$qb = new QueryBuilder();

        if (isset($config['id_config'])) {
            $qb->update('mc_magixcartpay_config',$data);
            return $this->executeUpdate($qb) !== false;
        } else {
            $qb->insert('mc_magixcartpay_config',$data);
            return $this->executeInsert($qb);
        }
    }

    /**
     * Récupère la liste paginée et filtrée de toutes les commandes
     */
    public function getOrdersList(int $page = 1, int $limit = 25, array$search = []): array|false
    {
        $qb = new QueryBuilder();

        $qb->select([
            'o.id_order',
            'o.reference',
            'o.type_doc',
            'o.status',
            'o.total_ttc',
            'o.date_add',
            "CONCAT_WS(' ', a.firstname, a.lastname) AS customer_name"
        ])
            ->from('mc_magixcartpay_order', 'o')
            ->leftJoin('mc_magixcartpay_order_address', 'a', 'o.id_order = a.id_order AND a.type_address = "billing"');

        if (!empty($search)) {
            $qb->orderBy('o.id_order', 'DESC');$nbc = 1;

            foreach ($search as $key =>$q) {
                if ($q !== '') {
                    $paramName = 'p' .$nbc;
                    $binds = [];

                    switch ($key) {
                        case 'id_order':
                            $binds[$paramName] =$q;
                            $qb->where("o.id_order = :{$paramName}", $binds);
                            break;
                        case 'reference':
                            $binds[$paramName] = '%' . $q . '\%';$qb->where("o.reference LIKE :{$paramName}", $binds);
                            break;
                        case 'type_doc':
                            $binds[$paramName] =$q;
                            $qb->where("o.type_doc = :{$paramName}", $binds);
                            break;
                        case 'status':
                            $binds[$paramName] =$q;
                            $qb->where("o.status = :{$paramName}", $binds);
                            break;
                        case 'customer_name':
                            $binds[$paramName] = '%' . $q . '\%';$qb->where("CONCAT_WS(' ', a.firstname, a.lastname) LIKE :{$paramName}", $binds);
                            break;
                        case 'date_add':
                            $formattedDate = class_exists('\Magepattern\Component\Tool\DateTool') ? DateTool::toSql((string)$q) :$q;
                            $binds[$paramName] = '%' . $formattedDate . '\%';$qb->where("o.date_add LIKE :{$paramName}", $binds);
                            break;
                    }
                    $nbc++;
                }
            }
        } else {
            $qb->orderBy('o.id_order', 'DESC');
        }

        return $this->executePaginatedQuery($qb, $page,$limit);
    }

    /**
     * Récupère le détail d'une commande passée (Lignes + Adresses)
     */
    public function getOrderDetails(int $idOrder, ?int $idAccount = null): array
    {
        $qb = new QueryBuilder();$qb->select('*')->from('mc_magixcartpay_order');

        if ($idAccount !== null) {$qb->where('id_order = :id AND id_account = :account', ['id' => $idOrder, 'account' =>$idAccount]);
        } else {
            $qb->where('id_order = :id', ['id' =>$idOrder]);
        }

        $order = $this->executeRow($qb);

        if (!$order) {
            return [];
        }

        // Lignes du panier
        $qbItems = new QueryBuilder();$qbItems->select('*')->from('mc_magixcartpay_order_item')->where('id_order = :id', ['id' => $idOrder]);$order['items'] = $this->executeAll($qbItems) ?: [];

        // Adresse de facturation
        $qbAddress = new QueryBuilder();$qbAddress->select('*')->from('mc_magixcartpay_order_address')
        ->where('id_order = :id AND type_address = "billing"', ['id' => $idOrder])->limit(1);$order['billing_address'] = $this->executeRow($qbAddress) ?: [];

        // Adresse de livraison
        $qbShipping = new QueryBuilder();$qbShipping->select('*')->from('mc_magixcartpay_order_address')
        ->where('id_order = :id AND type_address = "shipping"', ['id' => $idOrder])->limit(1);$order['shipping_address'] = $this->executeRow($qbShipping) ?: [];

        return $order;
    }

    /**
     * Met à jour le statut d'une commande
     */
    public function updateOrderStatus(int $idOrder, string$status): bool
    {
        $qb = new QueryBuilder();$qb->update('mc_magixcartpay_order', [
        'status'   => $status,
        'date_upd' => date('Y-m-d H:i:s')
    ])->where('id_order = :id', ['id' => $idOrder]);

        $result = $this->executeUpdate($qb) !== false;

        if ($result) {
            $qbFetch = new QueryBuilder();$qbFetch->select('reference')
                ->from('mc_magixcartpay_order')
                ->where('id_order = :id', ['id' => $idOrder])
                ->limit(1);
            $orderData = $this->executeRow($qbFetch);

            if ($orderData) {$this->bootCartAddons();

                HookManager::triggerFilter('actionOrderStatusUpdated', true, [
                    'order_ref' => $orderData['reference'],
                    'status'    => $status,
                    'is_admin'  => true
                ]);
            }
        }

        return $result;
    }

    /**
     * Convertit un devis (quotation) en commande (order) au statut choisi ('pending' ou 'paid')
     */
    public function convertQuotationToOrder(
        int $idOrder,
        string $paymentMethod = 'bank_wire',
        string $shippingMethod = 'pickup',
        string $targetStatus = 'pending'
    ): string|false {
        if (!in_array($targetStatus, ['pending', 'paid'], true)) {$targetStatus = 'pending';
        }

        $qbFetch = new QueryBuilder();
        $qbFetch->select(['id_order', 'reference', 'type_doc', 'total_ttc'])
            ->from('mc_magixcartpay_order')
            ->where('id_order = :id', ['id' => $idOrder])
            ->limit(1);

        $order = $this->executeRow($qbFetch);

        if (!$order) {
            return false;
        }
        if (($order['type_doc'] ?? '') !== 'quotation') {
            return false;
        }
        if ((float)($order['total_ttc'] ?? 0) <= 0) {
            return false;
        }

        $newRef = preg_replace('/^DEV-/', 'ORD-', (string)$order['reference']);
        if (!$newRef || $newRef ===$order['reference'] || $this->getOrderByRef($newRef)) {
            do {
                $newRef = 'ORD-' . date('Ymd') . '-' . random_int(1000, 9999);
            } while ($this->getOrderByRef($newRef));
        }

        $qb = new QueryBuilder();$qb->update('mc_magixcartpay_order', [
            'reference'       => $newRef,
            'type_doc'        => 'order',
            'status'          => $targetStatus,
            'payment_method'  => $paymentMethod,
            'shipping_method' => $shippingMethod,
            'date_upd'        => date('Y-m-d H:i:s')
        ])->where('id_order = :id', ['id' => $idOrder]);

        if ($this->executeUpdate($qb) !== false) {$this->bootCartAddons();

            HookManager::triggerFilter('actionQuotationConverted', true, [
                'id_order'        => $idOrder,
                'old_ref'         => $order['reference'],
                'order_ref'       => $newRef,
                'status'          => $targetStatus,
                'payment_method'  => $paymentMethod,
                'shipping_method' => $shippingMethod,
                'is_admin'        => true
            ]);

            // Si confirmée directement en 'paid', on déclenche les addons (ex: génération + envoi facture MagixInvoice)
            if ($targetStatus === 'paid') {
                HookManager::triggerFilter('actionOrderStatusUpdated', true, [
                    'order_ref'     => $newRef,
                    'status'        => 'paid',
                    'is_admin'      => true,
                    'is_conversion' => true
                ]);
            }

            return $newRef;
        }

        return false;
    }

    /**
     * Supprime une commande et toutes ses données liées
     */
    public function deleteOrder(int $idOrder): bool
    {
        $qb = new QueryBuilder();
        $qb->delete('mc_magixcartpay_order')->where('id_order = :id', ['id' =>$idOrder]);
        return $this->executeDelete($qb);
    }

    /**
     * Retourne les compteurs de maintenance de la table mc_magixcartpay_cart
     *
     * @return array{total: int, ghost_24h: int, anon_30d: int}
     */
    public function getCartMaintenanceStats(int $emptyHours = 24, int $anonDays = 30): array
    {
        $emptyCutoff = date('Y-m-d H:i:s', strtotime("-{$emptyHours} hours"));
        $anonCutoff  = date('Y-m-d H:i:s', strtotime("-{$anonDays} days"));

        $qbTotal = new QueryBuilder();
        $qbTotal->select('COUNT(id_cart) AS total')->from('mc_magixcartpay_cart');
        $totalRow = $this->executeRow($qbTotal);

        $qbGhost = new QueryBuilder();
        $qbGhost->select('COUNT(c.id_cart) AS total')
            ->from('mc_magixcartpay_cart', 'c')
            ->leftJoin('mc_magixcartpay_cart_item', 'ci', 'c.id_cart = ci.id_cart')
            ->where('ci.id_item IS NULL AND c.date_upd < :cutoff', ['cutoff' => $emptyCutoff]);
        $ghostRow = $this->executeRow($qbGhost);

        $qbAnon = new QueryBuilder();
        $qbAnon->select('COUNT(id_cart) AS total')
            ->from('mc_magixcartpay_cart')
            ->where('id_account IS NULL AND date_upd < :cutoff', ['cutoff' => $anonCutoff]);
        $anonRow = $this->executeRow($qbAnon);

        return [
            'total'     => (int)($totalRow['total'] ?? 0),
            'ghost_24h' => (int)($ghostRow['total'] ?? 0),
            'anon_30d'  => (int)($anonRow['total'] ?? 0)
        ];
    }

    /**
     * Purge sans clause IN() :
     *  1) Paniers fantômes (vides, inactifs > $emptyHours h)
     *  2) Paniers anonymes abandonnés (id_account IS NULL, inactifs > $anonDays j)
     *
     * @return array{ghost_deleted: int, anon_deleted: int, total_deleted: int}
     */
    public function cleanAbandonedCarts(int $emptyHours = 24, int $anonDays = 30, string $mode = 'recommended'): array
    {
        $emptyCutoff = date('Y-m-d H:i:s', strtotime("-{$emptyHours} hours"));
        $anonCutoff  = date('Y-m-d H:i:s', strtotime("-{$anonDays} days"));

        $ghostCount = 0;
        $anonCount  = 0;

        // 1. Paniers fantômes (0 article et inactifs > $emptyHours heures)
        if ($mode === 'ghost_only' || $mode === 'recommended') {
            $qbCountGhost = new QueryBuilder();
            $qbCountGhost->select('COUNT(c.id_cart) AS total')
                ->from('mc_magixcartpay_cart', 'c')
                ->leftJoin('mc_magixcartpay_cart_item', 'ci', 'c.id_cart = ci.id_cart')
                ->where('ci.id_item IS NULL AND c.date_upd < :cutoff', ['cutoff' => $emptyCutoff]);
            $ghostCount = (int)(($this->executeRow($qbCountGhost))['total'] ?? 0);

            if ($ghostCount > 0) {
                $qbDelGhost = new QueryBuilder();
                $qbDelGhost->delete('mc_magixcartpay_cart')
                    ->where(
                        'date_upd < :cutoff AND NOT EXISTS (SELECT 1 FROM mc_magixcartpay_cart_item ci WHERE ci.id_cart = mc_magixcartpay_cart.id_cart)',
                        ['cutoff' => $emptyCutoff]
                    );
                $this->executeDelete($qbDelGhost);
            }
        }

        // 2. Paniers anonymes abandonnés (> $anonDays jours, avec ou sans articles)
        if ($mode === 'recommended') {
            $qbCountAnon = new QueryBuilder();
            $qbCountAnon->select('COUNT(id_cart) AS total')
                ->from('mc_magixcartpay_cart')
                ->where('id_account IS NULL AND date_upd < :cutoff', ['cutoff' => $anonCutoff]);
            $anonCount = (int)(($this->executeRow($qbCountAnon))['total'] ?? 0);

            if ($anonCount > 0) {
                $qbDelAnonItems = new QueryBuilder();
                $qbDelAnonItems->delete('mc_magixcartpay_cart_item')
                    ->where(
                        'id_cart IN (SELECT id_cart FROM mc_magixcartpay_cart WHERE id_account IS NULL AND date_upd < :cutoff)',
                        ['cutoff' => $anonCutoff]
                    );
                $this->executeDelete($qbDelAnonItems);

                $qbDelAnon = new QueryBuilder();
                $qbDelAnon->delete('mc_magixcartpay_cart')
                    ->where('id_account IS NULL AND date_upd < :cutoff', ['cutoff' => $anonCutoff]);
                $this->executeDelete($qbDelAnon);
            }
        }

        return [
            'ghost_deleted' => $ghostCount,
            'anon_deleted'  => $anonCount,
            'total_deleted' => $ghostCount + $anonCount
        ];
    }


    /**
     * Récupère la liste des plugins actifs qui ciblent Magixcartpay (Addons)
     */
    public function getActiveAddonsForCart(): array
    {
        $qb = new QueryBuilder();$qb->select('p.name')
        ->from('mc_plugins_module', 'pm')
        ->join('mc_plugins', 'p', 'pm.plugin_name = p.name')
        ->where('pm.module_name = "magixcartpay" AND pm.active = 1');

        $addons = $this->executeAll($qb);

        $activeAddons = [];
        if ($addons) {
            foreach ($addons as$addon) {
                $activeAddons[] =$addon['name'];
            }
        }

        return $activeAddons;
    }

    /**
     * Charge manuellement les Boot.php des addons liés
     */
    public function bootCartAddons(): void
    {
        $activeAddonsNames = $this->getActiveAddonsForCart();

        foreach ($activeAddonsNames as $pluginName) {
            $bootFile = ROOT_DIR . 'plugins' . DS . $pluginName . DS . 'Boot.php';

            if (file_exists($bootFile)) {
                try {
                    require_once $bootFile;

                    $bootClass = "\\Plugins\\" . $pluginName . "\\Boot";
                    if (class_exists($bootClass)) {
                        $bootInstance = new $bootClass();
                        if (method_exists($bootInstance, 'register')) {
                            $bootInstance->register();
                        }
                    }
                } catch (\Throwable $e) {
                    error_log("Erreur chargement addon Magixcartpay ({$pluginName}) : " . $e->getMessage());
                }
            }
        }
    }

    /**
     * Récupère une commande via sa référence unique (utilisé par les Hooks d'addons)
     */
    public function getOrderByRef(string $reference): array|false
    {
        $qb = new QueryBuilder();$qb->select('*')
        ->from('mc_magixcartpay_order')
        ->where('reference = :ref', ['ref' => $reference])
        ->limit(1);

        return $this->executeRow($qb);
    }
}