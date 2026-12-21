<?php
declare(strict_types=1);

namespace Plugins\Magixcartpay\src;

use App\Backend\Controller\BaseController;
use App\Component\Db\GlobalDataDb;
use App\Component\Hook\HookManager;
use Plugins\Magixcartpay\db\MagixcartpayDb;
use Magepattern\Component\Debug\Logger;
use Magepattern\Component\HTTP\Request;
use Magepattern\Component\Tool\FormTool;
use Magepattern\Component\Tool\SmartyTool;
use Magepattern\Component\Tool\MailTool;
use Magepattern\Component\Tool\StringTool;

class BackendController extends BaseController
{
    public function run(): void
    {
        SmartyTool::addTemplateDir('admin', ROOT_DIR . 'plugins' . DS . 'Magixcartpay' . DS . 'views' . DS . 'admin');

        $action = $_GET['action'] ?? null;

        if (isset($_GET['edit'])) {
            $action = 'edit';
        }

        if ($action === 'clean_carts' && Request::isMethod('POST')) {
            $this->processCleanCarts();
            return;
        }

        if ($action === 'save_config' && Request::isMethod('POST')) {
            $this->processSaveConfig();
            return;
        }

        if ($action === 'update_status' && Request::isMethod('POST')) {
            $this->processUpdateStatus();
            return;
        }

        if ($action === 'convert_to_order' && Request::isMethod('POST')) {
            $this->processConvertToOrder();
            return;
        }

        if ($action === 'delete') {
            $this->processDelete();
            return;
        }

        if ($action && method_exists($this, $action)) {
            $this->$action();
            return;
        }

        $this->index();
    }

    /**
     * Liste les commandes (Point d'entrée par défaut)
     */
    public function index(): void
    {
        $db = new MagixcartpayDb();

        $targetColumns = ['id_order', 'reference', 'type_doc', 'customer_name', 'total_ttc', 'status', 'date_add'];
        $rawScheme = $db->getTableScheme('mc_magixcartpay_order');
        $rawScheme[] = ['column' => 'customer_name', 'type' => 'varchar(255)'];

        $associations = [
            'id_order' => [
                'title' => 'id', 'type' => 'text', 'class' => 'text-center text-muted small px-4',
                'input' => ['type' => 'text']
            ],
            'reference' => [
                'title' => 'Référence', 'type' => 'text', 'class' => 'fw-bold',
                'input' => ['type' => 'text']
            ],
            'type_doc' => [
                'title' => 'Type', 'type' => 'enum', 'class' => 'text-center px-3', 'enum' => 'doc_',
                'input' => [
                    'type'   => 'select',
                    'values' => [
                        ['v' => 'order', 'name' => 'Vente'],
                        ['v' => 'quotation', 'name' => 'Devis']
                    ]
                ]
            ],
            'customer_name' => [
                'title' => 'Client', 'type' => 'text', 'class' => '',
                'input' => ['type' => 'text']
            ],
            'total_ttc' => [
                'title' => 'Total', 'type' => 'price', 'class' => 'text-end fw-bold text-success',
                'input' => ['type' => 'text']
            ],
            'status' => [
                'title' => 'Statut', 'type' => 'enum', 'class' => 'text-center px-3', 'enum' => 'order_',
                'input' => [
                    'type'   => 'select',
                    'values' => [
                        ['v' => 'pending', 'name' => 'En attente'],
                        ['v' => 'paid', 'name' => 'Payée'],
                        ['v' => 'failed', 'name' => 'Échouée'],
                        ['v' => 'shipped', 'name' => 'Expédiée'],
                        ['v' => 'canceled', 'name' => 'Annulée']
                    ]
                ]
            ],
            'date_add' => [
                'title' => 'Date', 'type' => 'date', 'class' => 'text-center text-nowrap text-muted small',
                'input' => ['type' => 'text', 'placeholder' => 'JJ/MM/AAAA']
            ]
        ];

        $this->getScheme($rawScheme, $targetColumns, $associations);

        $page   = Request::isGet('page') ? (int)$_GET['page'] : 1;
        $limit  = Request::isGet('offset') ? (int)$_GET['offset'] : 25;
        $search = $_GET['search'] ?? [];

        $result = $db->getOrdersList($page, $limit, $search);

        $meta = [];
        if ($result !== false) {
            $this->getItems('ordersList', $result['data'], true, $result['meta']);
            $meta = $result['meta'];
        }

        $token = $this->session->getToken();
        $this->view->assign([
            'idcolumn'   => 'id_order',
            'hashtoken'  => $token,
            'url_token'  => urlencode($token),
            'get_search' => $search,
            'sortable'   => false,
            'checkbox'   => true,
            'edit'       => true,
            'dlt'        => true,
            'meta'       => $meta
        ]);

        $this->view->display('index.tpl');
    }

    /**
     * Affiche le détail d'une commande
     */
    public function edit(): void
    {
        $idOrder = (int)($_GET['edit'] ?? $_GET['id_order'] ?? 0);

        if ($idOrder <= 0) {
            header('Location: index.php?controller=Magixcartpay');
            exit;
        }

        $db = new MagixcartpayDb();
        $this->view->assign([
            'order'     => $db->getOrderDetails($idOrder),
            'hashtoken' => $this->session->getToken()
        ]);

        $this->view->display('edit.tpl');
    }

    /**
     * Page de configuration
     */
    public function config(): void
    {
        $db = new MagixcartpayDb();
        $this->view->assign([
            'config'     => $db->getConfig(),
            'cart_stats' => $db->getCartMaintenanceStats(24, 30),
            'hashtoken'  => $this->session->getToken()
        ]);
        $this->view->display('config.tpl');
    }

    private function processSaveConfig(): void
    {
        if (ob_get_length()) ob_clean();

        $token = $_POST['hashtoken'] ?? '';
        if (!$this->session->validateToken($token)) {
            $this->jsonResponse(false, 'Session expirée.');
        }

        $data = [
            'quotation_enabled' => isset($_POST['quotation_enabled']) ? 1 : 0,
            'order_enabled'     => isset($_POST['order_enabled']) ? 1 : 0,
            'bank_wire'         => isset($_POST['bank_wire']) ? 1 : 0,
            'price_display'     => in_array($_POST['price_display'] ?? '', ['htva', 'ttc'], true) ? $_POST['price_display'] : 'ttc',
            'account_owner'     => FormTool::simpleClean($_POST['account_owner'] ?? ''),
            'bank_account'      => FormTool::simpleClean($_POST['bank_account'] ?? ''),
            'bank_address'      => FormTool::simpleClean($_POST['bank_address'] ?? ''),
            'email_contact'     => FormTool::simpleClean($_POST['email_contact'] ?? ''),
            'email_sender'      => FormTool::simpleClean($_POST['email_sender'] ?? '')
        ];

        $db = new MagixcartpayDb();
        if ($db->saveConfig($data)) {
            $this->jsonResponse(true, 'Configuration enregistrée.', ['type' => 'update']);
        } else {
            $this->jsonResponse(false, 'Erreur lors de l\'enregistrement.');
        }
    }

    /**
     * Change le statut de la commande depuis l'interface `edit.tpl`
     */
    private function processUpdateStatus(): void
    {
        if (ob_get_length()) ob_clean();

        $token = $_POST['hashtoken'] ?? '';
        if (!$this->session->validateToken($token)) {
            $this->jsonResponse(false, 'Session expirée.');
        }

        $idOrder = (int)($_POST['id_order'] ?? 0);
        $status = FormTool::simpleClean($_POST['status'] ?? '');

        if ($idOrder > 0 && in_array($status, ['pending', 'paid', 'failed', 'shipped', 'canceled'], true)) {
            $db = new MagixcartpayDb();
            if ($db->updateOrderStatus($idOrder, $status)) {
                $this->jsonResponse(true, 'Le statut de la commande a été mis à jour.', [
                    'type'   => 'update',
                    'reload' => true
                ]);
            }
        }
        $this->jsonResponse(false, 'Erreur lors de la mise à jour.');
    }

    /**
     * Convertit un devis en commande depuis l'interface `edit.tpl`
     */
    private function processConvertToOrder(): void
    {
        if (ob_get_length()) ob_clean();

        $token = $_POST['hashtoken'] ?? '';
        if (!$this->session->validateToken($token)) {
            $this->jsonResponse(false, 'Session expirée.');
        }

        $idOrder        = (int)($_POST['id_order'] ?? 0);
        $paymentMethod  = FormTool::simpleClean($_POST['payment_method'] ?? 'bank_wire');
        $shippingMethod = FormTool::simpleClean($_POST['shipping_method'] ?? 'pickup');
        $targetStatus   = FormTool::simpleClean($_POST['target_status'] ?? 'pending');

        if ($paymentMethod === '') {
            $paymentMethod = 'bank_wire';
        }
        if ($shippingMethod === '') {
            $shippingMethod = 'pickup';
        }
        if (!in_array($targetStatus, ['pending', 'paid'], true)) {
            $targetStatus = 'pending';
        }

        // L'e-mail d'instructions de paiement n'est autorisé qu'en statut 'pending'
        $sendEmail = ($targetStatus === 'pending') && isset($_POST['send_email']) && $_POST['send_email'] === '1';

        if ($idOrder > 0) {
            $db = new MagixcartpayDb();
            $currentOrder = $db->getOrderDetails($idOrder);

            if (empty($currentOrder) || ($currentOrder['type_doc'] ?? '') !== 'quotation') {
                $this->jsonResponse(false, 'Ce document n\'est pas un devis convertible.');
            }

            if ((float)($currentOrder['total_ttc'] ?? 0) <= 0) {
                $this->jsonResponse(false, 'Impossible de convertir un devis d\'un montant de 0,00 € en commande.');
            }

            $newRef = $db->convertQuotationToOrder($idOrder, $paymentMethod, $shippingMethod, $targetStatus);

            if ($newRef !== false) {
                if ($targetStatus === 'paid') {
                    if (ob_get_length()) ob_clean();
                    $this->jsonResponse(
                        true,
                        "Le devis a été converti et confirmé en commande payée ({$newRef}).",
                        ['type' => 'update', 'reload' => true]
                    );
                }

                if ($sendEmail) {
                    $mailResult = $this->sendConversionEmail($db, $idOrder);
                    if (ob_get_length()) ob_clean();

                    if (!$mailResult['sent']) {
                        $detail = !empty($mailResult['error']) ? ' : ' . $mailResult['error'] : '';
                        $this->jsonResponse(
                            false,
                            "Devis converti en commande ({$newRef}), mais l'e-mail n'a pas pu être envoyé{$detail}"
                        );
                    }

                    $this->jsonResponse(
                        true,
                        "Le devis a été converti en commande ({$newRef}) et l'e-mail d'instructions a été envoyé au client.",
                        ['type' => 'update', 'reload' => true]
                    );
                }

                if (ob_get_length()) ob_clean();

                $this->jsonResponse(true, "Le devis a été converti en commande en attente ({$newRef}).", [
                    'type'   => 'update',
                    'reload' => true
                ]);
            }
        }

        if (ob_get_length()) ob_clean();
        $this->jsonResponse(false, 'Impossible de convertir ce devis en commande.');
    }

    /**
     * Envoie l'e-mail de confirmation client sur le même modèle que MagixInvoice::sendInvoiceEmail()
     *
     * @return array{sent: bool, error: string}
     */
    private function sendConversionEmail(MagixcartpayDb $db, int $idOrder): array
    {
        $obLevel = ob_get_level();
        ob_start();

        try {
            $order = $db->getOrderDetails($idOrder);
            $address = $order['billing_address'] ?? [];
            $clientEmail = (string)($address['email'] ?? '');

            if (empty($order) || $clientEmail === '' || !StringTool::isMail($clientEmail)) {
                return ['sent' => false, 'error' => 'Adresse e-mail client invalide ou manquante'];
            }

            $cartConfig   = $db->getConfig();
            $siteSettings = $db->getSiteSettings();

            // Contexte universel du layout e-mail (companyData, logo, logoFooter)
            $emailContext = [
                'companyData' => [],
                'logos'       => ['header' => null, 'footer' => null]
            ];
            if (class_exists(GlobalDataDb::class)) {
                $globalDb = new GlobalDataDb();
                $emailContext = $globalDb->getEmailContextData();
            }

            // 1. Configuration de l'instance Smarty front (identique à InvoiceService)
            $smarty = SmartyTool::getInstance('front');

            $skinFolder = (string)($siteSettings['theme']['value'] ?? 'default');
            $protocol   = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https://' : 'http://';
            $siteUrl    = rtrim($protocol . ($_SERVER['HTTP_HOST'] ?? ''), '/');

            $smarty->addTemplateDir(ROOT_DIR . 'skin' . DS . $skinFolder);
            if ($skinFolder !== 'default' && is_dir(ROOT_DIR . 'skin' . DS . 'default')) {
                $smarty->addTemplateDir(ROOT_DIR . 'skin' . DS . 'default');
            }
            $smarty->addTemplateDir(ROOT_DIR . 'plugins' . DS . 'Magixcartpay' . DS . 'views' . DS . 'front');

            // Chargement des traductions front via addConfigDir + configLoad (Smarty 5)
            $langIso = 'fr';
            $currentLangVars = $smarty->getTemplateVars('current_lang');
            if (isset($currentLangVars['iso_lang'])) {
                $langIso = strtolower((string)$currentLangVars['iso_lang']);
            } elseif (!empty($_SESSION['locale'])) {
                $langIso = strtolower((string)$_SESSION['locale']);
            }

            $i18nDir = ROOT_DIR . 'plugins' . DS . 'Magixcartpay' . DS . 'i18n' . DS . 'front';
            if (is_dir($i18nDir)) {
                $smarty->addConfigDir($i18nDir);
                if (file_exists($i18nDir . DS . $langIso . '.conf')) {
                    $smarty->configLoad($langIso . '.conf');
                } elseif (file_exists($i18nDir . DS . 'fr.conf')) {
                    $smarty->configLoad('fr.conf');
                }
            }

            // Enregistrement du tag {hook} via le pont officiel Smarty de HookManager
            if (!isset($smarty->registered_plugins['function']['hook'])) {
                $smarty->registerPlugin('function', 'hook', [HookManager::class, 'smartyHook']);
            }

            // 2. Formatage des données commande pour emails/order_confirmation.tpl
            $cartItems = [];
            $taxRate = 21.00;
            foreach ($order['items'] as $idx => $item) {
                if ($idx === 0 && isset($item['tax_rate'])) {
                    $taxRate = (float)$item['tax_rate'];
                }
                $unitPrice = (float)$item['unit_price_ht'];
                $qty = max(1, (int)$item['quantity']);

                $cartItems[] = [
                    'name'        => $item['product_name'],
                    'reference'   => $item['product_reference'] ?? '',
                    'quantity'    => $qty,
                    'unit_price'  => $unitPrice,
                    'total_price' => round($unitPrice * $qty, 2)
                ];
            }

            $cartData = [
                'items'   => $cartItems,
                'summary' => [
                    'total_ht'          => (float)$order['total_products_ht'],
                    'total_shipping_ht' => (float)$order['total_shipping_ht'],
                    'tax_rate'          => $taxRate,
                    'total_tax'         => (float)$order['total_tax'],
                    'total_ttc'         => (float)$order['total_ttc']
                ]
            ];

            $shippingAddress = $order['shipping_address'] ?? [];
            if (!empty($shippingAddress) && empty($shippingAddress['phone'])) {
                $shippingAddress['phone'] = $address['phone'] ?? '';
            }

            $emailData = [
                'reference'       => $order['reference'],
                'address'         => $address,
                'shippingAddress' => $shippingAddress,
                'cart'            => $cartData,
                'type_doc'        => 'order',
                'config'          => $cartConfig,
                'payment_method'  => $order['payment_method'],
                'site_url'        => $siteUrl,
                'skin_url'        => $siteUrl . '/skin/' . $skinFolder,
                'base_url'        => $siteUrl . '/',
                'companyData'     => $emailContext['companyData'] ?? [],
                'logo'            => $emailContext['logos']['header'] ?? null,
                'logoFooter'      => $emailContext['logos']['footer'] ?? null
            ];

            // 3. Rendu manuel garanti du template front par chemin absolu
            $tplPath = ROOT_DIR . 'plugins' . DS . 'Magixcartpay' . DS . 'views' . DS . 'front' . DS . 'emails' . DS . 'order_confirmation.tpl';
            if (!file_exists($tplPath)) {
                return ['sent' => false, 'error' => 'Template introuvable : ' . $tplPath];
            }

            $oldCaching = $smarty->caching;
            $smarty->caching = 0;
            $smarty->assign($emailData);
            $htmlBody = $smarty->fetch($tplPath);
            $smarty->caching = $oldCaching;

            // 4. Envoi via MailTool (configuration SMTP identique à InvoiceService)
            $isSmtp = isset($siteSettings['smtp_enabled']['value']) && $siteSettings['smtp_enabled']['value'] == '1';
            $options = [
                'setHost'       => $siteSettings['set_host']['value'] ?? '',
                'setPort'       => (int)($siteSettings['set_port']['value'] ?? 25),
                'setEncryption' => $siteSettings['set_encryption']['value'] ?? '',
                'setUsername'   => $siteSettings['set_username']['value'] ?? '',
                'setPassword'   => $siteSettings['set_password']['value'] ?? '',
            ];

            $mailer = new MailTool($isSmtp ? 'smtp' : 'mail', $options);

            $clientName   = trim(($address['firstname'] ?? '') . ' ' . ($address['lastname'] ?? ''));
            $senderEmail  = !empty($cartConfig['email_sender']) ? $cartConfig['email_sender'] : ($siteSettings['mail_sender']['value'] ?? 'noreply@votresite.com');
            $companyName  = $siteSettings['company_name']['value'] ?? (string)($smarty->getConfigVars('cartpay_mail_sender_sales') ?: 'Service Commercial');
            $subjectLabel = (string)($smarty->getConfigVars('cartpay_mail_subject_order') ?: 'Confirmation de votre commande');
            $subject      = $subjectLabel . ' - ' . $order['reference'];

            $email = $mailer->createMessage(
                $subject,
                $companyName . ' <' . $senderEmail . '>',
                $senderEmail,
                [$clientEmail => $clientName],
                $htmlBody
            );

            if (!$mailer->send($email)) {
                return ['sent' => false, 'error' => 'Échec lors de l\'envoi SMTP (MailTool::send)'];
            }

            return ['sent' => true, 'error' => ''];
        } catch (\Throwable $e) {
            Logger::getInstance()->log("Erreur envoi conversion devis (#{$idOrder}) : " . $e->getMessage(), "error");
            return ['sent' => false, 'error' => $e->getMessage()];
        } finally {
            while (ob_get_level() > $obLevel) {
                ob_end_clean();
            }
        }
    }

    private function processDelete(): void
    {
        if (ob_get_length()) ob_clean();

        $ids = $_POST['ids'] ?? [$_POST['id'] ?? null];
        $cleanIds = array_filter(array_map('intval', (array)$ids));

        if (!empty($cleanIds)) {
            $db = new MagixcartpayDb();
            $successCount = 0;

            foreach ($cleanIds as $idOrder) {
                if ($db->deleteOrder($idOrder)) {
                    $successCount++;
                }
            }

            if ($successCount > 0) {
                $msg = $successCount > 1 ? 'Les commandes ont été supprimées.' : 'La commande a été supprimée.';
                echo $this->json->encode(['success' => true, 'message' => $msg, 'ids' => $cleanIds]);
                exit;
            }
        }
        echo $this->json->encode(['success' => false, 'message' => 'Aucune commande sélectionnée.']);
        exit;
    }

    private function processCleanCarts(): void
    {
        if (ob_get_length()) ob_clean();

        $token = $_POST['hashtoken'] ?? '';
        if (!$this->session->validateToken($token)) {
            $this->jsonResponse(false, 'Session expirée.');
        }

        $mode = in_array($_POST['clean_mode'] ?? '', ['ghost_only', 'recommended'], true)
            ? (string)$_POST['clean_mode']
            : 'recommended';

        $db = new MagixcartpayDb();
        $res = $db->cleanAbandonedCarts(24, 30, $mode);

        if ($res['total_deleted'] === 0) {
            $this->jsonResponse(true, 'Aucun panier à nettoyer pour le moment.', ['type' => 'update']);
        }

        $msg = "Nettoyage terminé : {$res['ghost_deleted']} panier(s) fantôme(s) vide(s) (> 24 h)";
        if ($mode === 'recommended') {
            $msg .= " et {$res['anon_deleted']} panier(s) anonyme(s) abandonné(s) (> 30 j)";
        }
        $msg .= ' supprimé(s).';

        $this->jsonResponse(true, $msg, [
            'type'   => 'update',
            'reload' => true
        ]);
    }
}