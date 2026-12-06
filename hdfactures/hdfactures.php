<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

class Hdfactures extends Module
{
    private const COMMENT = 'HDFACTURES_COMMENT';
    private const BANNER = 'HDFACTURES_BANNER';
    private const MAX_BYTES = 5242880;
    private const MAX_PIXELS = 6000000;

    public const TTC = 'HDFACTURES_TTC';
    public const VAT = 'HDFACTURES_VAT';
    public const IDENTIFIERS = 'HDFACTURES_IDENTIFIERS';

    public function __construct()
    {
        $this->name = 'hdfactures';
        $this->tab = 'billing_invoicing';
        $this->version = '1.1.0';
        $this->author = 'Hervé D';
        $this->bootstrap = true;
        $this->ps_versions_compliancy = ['min' => '9.2.0', 'max' => _PS_VERSION_];
        parent::__construct();
        $this->displayName = 'Factures PDF';
        $this->description = 'Réunit le commentaire client, les prix TTC, les identifiants professionnels le bandeau et les mentions d’exonération de TVA des factures PDF.';
    }

    public function install()
    {
        foreach (['invoicepresentation', 'invoicecustomercomment', 'om_invoicebanner'] as $moduleName) {
            if (Module::isInstalled($moduleName)) {
                $this->_errors[] = 'Désinstallez les anciens modules de facture avant d’installer Factures PDF. Conservez d’abord vos réglages et votre image.';
                return false;
            }
        }

        if (defined('_PS_DISABLE_OVERRIDES_') && _PS_DISABLE_OVERRIDES_) {
            $this->_errors[] = 'Activez les surcharges PrestaShop pour installer Factures PDF.';
            return false;
        }
        if (!parent::install()) {
            return false;
        }
        if ($this->registerHook('displayPDFInvoice') && $this->installExemptionStorage() && $this->installExemptionTab()) {
            return true;
        }

        parent::uninstall();

        return false;
    }

    private const EXEMPTIONS = [
        'eu' => 'Exonération de TVA — article 262 ter, I du CGI',
        'drom' => 'Exonération de TVA — article 294 du CGI',
        'export' => 'Exonération de TVA — article 262, I, 1° du CGI',
    ];

    public function installExemptionTab(): bool
    {
        $className = 'AdminHdFacturesExemptions';
        if (Tab::getIdFromClassName($className)) {
            return true;
        }

        $parentId = (int) Tab::getIdFromClassName('AdminParentOrders');
        if (!$parentId) {
            return false;
        }

        $tab = new Tab();
        $tab->class_name = $className;
        $tab->module = $this->name;
        $tab->id_parent = $parentId;
        $tab->active = true;
        foreach (Language::getLanguages(false) as $language) {
            $tab->name[(int) $language['id_lang']] = 'Exos de TVA';
        }

        return $tab->add();
    }

    public function installExemptionStorage(): bool
    {
        return Db::getInstance()->execute(
            'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'invoicepresentation_exemption` (
                id_order_invoice INT UNSIGNED NOT NULL,
                id_shop INT UNSIGNED NOT NULL,
                regime VARCHAR(8) NOT NULL,
                customer_vat VARCHAR(64) NOT NULL,
                seller_vat VARCHAR(64) NOT NULL,
                id_employee INT UNSIGNED NOT NULL,
                date_add DATETIME NOT NULL,
                PRIMARY KEY (id_order_invoice)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        ) && $this->registerHook('actionGetPdfTemplateObject');
    }

    public function hookActionGetPdfTemplateObject(array $params): void
    {
        $invoice = $params['object'] ?? null;
        $smarty = $params['smarty'] ?? null;
        if (($params['template'] ?? '') !== PDF::TEMPLATE_INVOICE || !$invoice instanceof OrderInvoice || !$smarty instanceof Smarty) {
            return;
        }

        $snapshot = Db::getInstance()->getRow(
            'SELECT regime, customer_vat, seller_vat FROM `' . _DB_PREFIX_ . 'invoicepresentation_exemption`
             WHERE id_order_invoice = ' . (int) $invoice->id
        );
        $regime = $snapshot['regime'] ?? '';
        $smarty->assign([
            'hdfactures_exemption' => self::EXEMPTIONS[$regime] ?? '',
            'hdfactures_exempt_customer_vat' => isset(self::EXEMPTIONS[$regime]) ? $snapshot['customer_vat'] : '',
            'hdfactures_exempt_seller_vat' => $regime === 'eu' ? $snapshot['seller_vat'] : '',
        ]);
    }

    private function getDeliveryRegime(Address $address): ?string
    {
        $country = strtoupper((string) Country::getIsoById((int) $address->id_country));
        if ($country === 'FR') {
            $postalCode = trim((string) $address->postcode);
            if (in_array($postalCode, ['97133', '97150'], true)) {
                return 'export';
            }
            $prefix = substr($postalCode, 0, 3);
            return match ($prefix) {
                '971', '972', '973', '974', '976' => 'drom',
                '975', '977', '978', '984', '986', '987', '988' => 'export',
                default => null,
            };
        }
        if (in_array($country, ['GP', 'MQ', 'GF', 'RE', 'YT'], true)) {
            return 'drom';
        }
        if (in_array($country, explode(' ', 'AT BE BG CY CZ DE DK EE ES FI GR HR HU IE IT LT LU LV MT NL PL PT RO SE SI SK'), true)) {
            return 'eu';
        }

        return $country !== '' && $country !== 'MC' ? 'export' : null;
    }

    private function saveExemption(): void
    {
        $orderId = $_POST['exemption_order'] ?? '';
        $invoiceNumber = $_POST['exemption_invoice_number'] ?? '';
        $regime = $_POST['exemption_regime'] ?? '';
        $seller = $_POST['exemption_seller_vat'] ?? '';
        if (!is_string($orderId) || !ctype_digit($orderId)
            || !is_string($invoiceNumber) || !ctype_digit($invoiceNumber) || (int) $invoiceNumber <= 0
            || !is_string($regime) || !isset(self::EXEMPTIONS[$regime])
            || !is_string($seller) || ($_POST['exemption_confirmed'] ?? '') !== '1'
        ) {
            throw new RuntimeException('Renseignez la commande, la facture et le motif validé.');
        }

        $order = new Order((int) $orderId);
        if (!Validate::isLoadedObject($order) || !in_array((int) $order->id_shop, array_map('intval', Shop::getContextListShopID()), true)) {
            throw new RuntimeException('Commande introuvable dans le contexte boutique actuel.');
        }
        $billing = new Address((int) $order->id_address_invoice);
        $delivery = new Address((int) $order->id_address_delivery);
        $vat = trim((string) $billing->vat_number);
        if ($order->isVirtual() || !Validate::isLoadedObject($billing) || !Validate::isLoadedObject($delivery)
            || $vat === '' || strlen($vat) > 64 || $this->getDeliveryRegime($delivery) !== $regime
        ) {
            throw new RuntimeException('Le numéro de TVA client ou la destination ne correspond pas au motif choisi.');
        }

        $invoiceId = (int) Db::getInstance()->getValue(
            'SELECT id_order_invoice FROM `' . _DB_PREFIX_ . 'order_invoice`
             WHERE id_order = ' . (int) $order->id . ' AND number = ' . (int) $invoiceNumber
        );
        $invoice = new OrderInvoice($invoiceId);
        if (!$invoiceId || !Validate::isLoadedObject($invoice)
            || abs((float) $invoice->total_paid_tax_incl - (float) $invoice->total_paid_tax_excl) >= 0.000001
        ) {
            throw new RuntimeException('La facture doit exister et avoir été émise sans TVA.');
        }

        $seller = strtoupper((string) preg_replace('/\s+/', '', $seller));
        if ($regime === 'eu' && !preg_match('/^FR[A-Z0-9]{2}[0-9]{9}$/D', $seller)) {
            throw new RuntimeException('Pour une livraison intracommunautaire, renseignez le numéro de TVA français du vendeur.');
        }
        $db = Db::getInstance();
        if ($db->getValue('SELECT id_order_invoice FROM `' . _DB_PREFIX_ . 'invoicepresentation_exemption` WHERE id_order_invoice = ' . $invoiceId)) {
            throw new RuntimeException('Un motif est déjà enregistré pour cette facture.');
        }

        if (!$db->insert('invoicepresentation_exemption', [
            'id_order_invoice' => $invoiceId,
            'id_shop' => (int) $order->id_shop,
            'regime' => pSQL($regime),
            'customer_vat' => pSQL($vat),
            'seller_vat' => $regime === 'eu' ? pSQL($seller) : '',
            'id_employee' => (int) $this->context->employee->id,
            'date_add' => date('Y-m-d H:i:s'),
        ])) {
            throw new RuntimeException('Impossible d’enregistrer le motif de la facture.');
        }
    }

    private function renderExemptionForm(string $url, string $token, array $values): string
    {
        $order = $values['exemption_order'] ?? '';
        $invoice = $values['exemption_invoice_number'] ?? '';
        $sellerVat = $values['exemption_seller_vat'] ?? '';
        $regime = $values['exemption_regime'] ?? '';
        $confirmed = ($values['exemption_confirmed'] ?? '') === '1';

        return '<form id="hdfactures-exemptions" class="panel" method="post" action="' . Tools::safeOutput($url . '#hdfactures-exemptions') . '">
            <h3>Facture exonérée hors métropole</h3>
            <p>Pour une facture déjà émise sans TVA et avec un numéro de TVA client renseigné. Le motif et les numéros sont conservés avec la facture.</p>
            <input type="hidden" name="hdfactures_token" value="' . Tools::safeOutput($token) . '">
            <div class="form-group">
                <label for="exemption-order">ID de la commande</label>
                <input class="form-control fixed-width-lg" type="number" min="1" required id="exemption-order" name="exemption_order" value="' . Tools::safeOutput($order) . '">
            </div>
            <div class="form-group">
                <label for="exemption-invoice">Numéro de facture, chiffres sans préfixe</label>
                <input class="form-control fixed-width-lg" type="number" min="1" required id="exemption-invoice" name="exemption_invoice_number" value="' . Tools::safeOutput($invoice) . '">
            </div>
            <div class="form-group">
                <label for="exemption-regime">Motif de l’exonération</label>
                <select class="form-control" id="exemption-regime" name="exemption_regime" required>
                    <option value="">Choisir un motif</option>
                    <option value="eu"' . ($regime === 'eu' ? ' selected' : '') . '>Livraison intracommunautaire</option>
                    <option value="drom"' . ($regime === 'drom' ? ' selected' : '') . '>Expédition vers un DROM</option>
                    <option value="export"' . ($regime === 'export' ? ' selected' : '') . '>Exportation par le vendeur ou pour son compte</option>
                </select>
            </div>
            <div class="form-group">
                <label for="exemption-seller-vat">Numéro de TVA du vendeur, requis pour une livraison intracommunautaire</label>
                <input class="form-control fixed-width-lg" id="exemption-seller-vat" name="exemption_seller_vat" maxlength="64" value="' . Tools::safeOutput($sellerVat) . '">
            </div>
            <div class="checkbox">
                <label><input type="checkbox" name="exemption_confirmed" value="1" required' . ($confirmed ? ' checked' : '') . '> Je confirme le motif fiscal, le justificatif d’expédition et, pour une livraison intracommunautaire, la validité du numéro de TVA du client.</label>
            </div>
            <button type="submit" class="btn btn-primary" name="save_hdfactures_exemption" value="1">Enregistrer le motif pour cette facture</button>
        </form>';
    }

    public function uninstall()
    {
        return parent::uninstall()
            && Configuration::deleteByName(self::TTC)
            && Configuration::deleteByName(self::VAT)
            && Configuration::deleteByName(self::IDENTIFIERS)
            && Configuration::deleteByName(self::COMMENT)
            && Configuration::deleteByName(self::BANNER);
    }

    public function getContent()
    {
        $token = hash_hmac('sha256', $this->name . ':' . (int) $this->context->employee->id, _COOKIE_KEY_);
        $feedback = '';
        $exemptionValues = [];

        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['save_hdfactures'])) {
            $provided = $_POST['hdfactures_token'] ?? null;
            $comment = $_POST[self::COMMENT] ?? null;
            $ttc = $_POST[self::TTC] ?? null;
            $vat = $_POST[self::VAT] ?? null;
            $identifiers = $_POST[self::IDENTIFIERS] ?? null;
            if (!is_string($provided) || !hash_equals($token, $provided)) {
                $feedback = $this->displayError('La session a expiré. Rechargez la page.');
            } elseif (!in_array($comment, ['0', '1'], true)
                || !in_array($ttc, ['0', '1'], true) || !in_array($vat, ['0', '1'], true)
                || !in_array($identifiers, ['0', '1'], true)) {
                $feedback = $this->displayError('Choisissez Oui ou Non pour chaque réglage.');
            } elseif (Configuration::updateValue(self::TTC, (int) $ttc)
                && Configuration::updateValue(self::VAT, (int) $vat)
                && Configuration::updateValue(self::IDENTIFIERS, (int) $identifiers)
                && Configuration::updateValue(self::COMMENT, (int) $comment)
            ) {
                $feedback = $this->displayConfirmation('Réglages enregistrés.');
            } else {
                $feedback = $this->displayError('Impossible d’enregistrer tous les réglages.');
            }
        }

        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['save_hdfactures_exemption'])) {
            $provided = $_POST['hdfactures_token'] ?? null;
            if (!is_string($provided) || !hash_equals($token, $provided)) {
                $feedback = $this->displayError('La session a expiré. Rechargez la page.');
            } else {
                try {
                    $this->saveExemption();
                    $feedback = $this->displayConfirmation('Motif enregistré pour cette facture.');
                } catch (RuntimeException $error) {
                    $exemptionValues = array_filter($_POST, 'is_string');
                    $feedback = $this->displayError(Tools::safeOutput($error->getMessage()));
                }
            }
        }

        $url = $this->context->link->getAdminLink('AdminModules', true, [], ['configure' => $this->name]);

        return $feedback . '<form class="panel" method="post" action="' . Tools::safeOutput($url) . '">
            <h3>Présentation des factures PDF</h3>
            <input type="hidden" name="hdfactures_token" value="' . $token . '">'
            . $this->renderChoice(self::COMMENT, 'Afficher le commentaire client', 'Affiche le commentaire saisi pendant la commande dès que la facture est générée, quel que soit le statut du règlement.')
            . $this->renderChoice(self::TTC, 'Afficher les lignes et sous-totaux en TTC', 'Choisis Non pour la présentation standard de PrestaShop. Le récapitulatif conserve le total HT, la TVA et le total TTC selon le régime de la facture.')
            . $this->renderChoice(self::VAT, 'Afficher le numéro de TVA du client', 'Affiche le numéro de TVA s’il est renseigné dans l’adresse de facturation de la commande.')
            . $this->renderChoice(self::IDENTIFIERS, 'Afficher le SIRET/NIF du client', 'Affiche le SIRET du compte client ou, selon les données disponibles, le SIRET/NIF de son adresse de facturation professionnelle.')
            . '<button class="btn btn-primary" type="submit" name="save_hdfactures" value="1">Enregistrer</button>
        </form>' . $this->renderBannerSettings($url, $token) . $this->renderExemptionForm($url, $token, $exemptionValues);
    }

    private function renderChoice(string $key, string $label, string $help): string
    {
        $enabled = (bool) Configuration::get($key);

        return '<div class="form-group">
            <label for="' . $key . '">' . Tools::safeOutput($label) . '</label>
            <select class="form-control fixed-width-lg" id="' . $key . '" name="' . $key . '">
                <option value="0"' . ($enabled ? '' : ' selected') . '>Non</option>
                <option value="1"' . ($enabled ? ' selected' : '') . '>Oui</option>
            </select>
            <p class="help-block">' . Tools::safeOutput($help) . '</p>
        </div>';
    }

    private function uploadDirectory(): string
    {
        return _PS_UPLOAD_DIR_ . 'hdfactures/';
    }

    private function selection(?int $shopId = null): string
    {
        return (string) Configuration::get(self::BANNER, null, null, $shopId);
    }

    private function uploadedPath(string $selection): ?string
    {
        if (!preg_match('/^[a-f0-9]{32}\.(?:jpg|png)$/D', $selection)) {
            return null;
        }

        return $this->uploadDirectory() . $selection;
    }

    private function imagePath(string $selection): ?string
    {
        $path = $this->uploadedPath($selection);

        return $path && is_readable($path) ? $path : null;
    }

    private function setSelection(string $selection): void
    {
        $previous = $this->selection();
        if (!Configuration::updateValue(self::BANNER, $selection)) {
            throw new RuntimeException('Impossible d’enregistrer le réglage du bandeau.');
        }

        $oldPath = $this->uploadedPath($previous);
        if (!$oldPath || $previous === $selection || !is_file($oldPath)) {
            return;
        }

        $remaining = (int) Db::getInstance()->getValue(
            'SELECT COUNT(*) FROM ' . _DB_PREFIX_ . 'configuration WHERE name = "' . self::BANNER . '" AND value = "' . pSQL($previous) . '"'
        );
        if ($remaining === 0) {
            @unlink($oldPath);
        }
    }

    private function importBanner(array $upload): void
    {
        $source = $upload['tmp_name'] ?? '';
        if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($source) || !is_uploaded_file($source)) {
            throw new RuntimeException('Sélectionnez une image à importer.');
        }

        if (filesize($source) > self::MAX_BYTES) {
            throw new RuntimeException('Le fichier doit peser au maximum 5 Mo.');
        }

        $size = @getimagesize($source);
        if (!$size || $size[0] * $size[1] > self::MAX_PIXELS || !in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
            throw new RuntimeException('Importez une image JPEG ou PNG de 6 mégapixels au maximum.');
        }

        if (!extension_loaded('gd')) {
            throw new RuntimeException('Activez l’extension PHP GD pour importer un bandeau.');
        }

        $jpeg = $size[2] === IMAGETYPE_JPEG;
        $image = $jpeg ? @imagecreatefromjpeg($source) : @imagecreatefrompng($source);
        if (!$image) {
            throw new RuntimeException('Cette image ne peut pas être lue.');
        }

        $dir = $this->uploadDirectory();
        if (!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir)) {
            imagedestroy($image);
            throw new RuntimeException('Le dossier des bandeaux ne peut pas être créé.');
        }

        $filename = bin2hex(random_bytes(16)) . ($jpeg ? '.jpg' : '.png');
        $destination = $dir . $filename;
        $stream = @fopen($destination, 'xb');
        if (!$stream) {
            imagedestroy($image);
            throw new RuntimeException('Le bandeau ne peut pas être enregistré.');
        }

        try {
            if (!$jpeg) {
                imagesavealpha($image, true);
            }
            $written = $jpeg ? imagejpeg($image, $stream, 92) : imagepng($image, $stream, 6);
        } finally {
            fclose($stream);
            imagedestroy($image);
        }

        if (!$written || !@chmod($destination, 0600) || !@getimagesize($destination)) {
            @unlink($destination);
            throw new RuntimeException('L’enregistrement de l’image a échoué.');
        }

        try {
            $this->setSelection($filename);
        } catch (Throwable $error) {
            @unlink($destination);
            throw $error;
        }
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }

    private function renderBannerSettings(string $actionUrl, string $csrf): string
    {
        $feedback = '';

        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && Tools::getIsset('hdfactures_banner_action')) {
            try {
                $provided = Tools::getValue('hdfactures_banner_csrf');
                if (!is_string($provided) || !hash_equals($csrf, $provided)) {
                    throw new RuntimeException('La session a expiré. Rechargez la page.');
                }

                switch (Tools::getValue('hdfactures_banner_action')) {
                    case 'upload':
                        $this->importBanner($_FILES['hdfactures_banner_image'] ?? []);
                        $feedback = $this->displayConfirmation('Bandeau importé.');
                        break;
                    case 'remove':
                        $this->setSelection('none');
                        $feedback = $this->displayConfirmation('Le bandeau a été retiré des factures.');
                        break;
                }
            } catch (RuntimeException $error) {
                $feedback = $this->displayError($error->getMessage());
            }
        }

        $selection = $this->selection();
        $path = $this->imagePath($selection);
        $status = !$path ? 'Aucun bandeau affiché' : 'Bandeau importé';
        $preview = '';
        if ($path && filesize($path) <= self::MAX_BYTES) {
            $mime = str_ends_with($path, '.png') ? 'image/png' : 'image/jpeg';
            $preview = '<p><img class="img-responsive" style="max-width: 620px; width:100%; height:auto" alt="Aperçu du bandeau actuel" src="data:' . $mime . ';base64,' . base64_encode(file_get_contents($path)) . '"></p>';
        }

        return $feedback . '
            <div class="panel">
                <h3>Bandeau des factures PDF</h3>
                <p><strong>' . $this->escape($status) . '</strong></p>
                <div style="display:flex;flex-wrap:wrap;align-items:center;gap:12px">
                    ' . $preview . '
                    <span id="hdfactures-banner-filename" role="status" style="overflow-wrap:anywhere"></span>
                </div>
                <form action="' . $this->escape($actionUrl) . '" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="hdfactures_banner_csrf" value="' . $this->escape($csrf) . '">
                    <div class="form-group">
                        <input id="hdfactures-banner-image" name="hdfactures_banner_image" type="file" accept="image/jpeg,image/png" hidden style="display:none">
                        <button type="button" id="hdfactures-banner-choose" class="btn btn-default" aria-describedby="hdfactures-banner-help">Choisir une image</button>
                        <p id="hdfactures-banner-help" class="help-block">JPEG ou PNG, 5 Mo et 6 mégapixels maximum. Utilisez de préférence une image horizontale.</p>
                    </div>
                    <button class="btn btn-primary" name="hdfactures_banner_action" value="upload">Importer le bandeau</button>
                    <button class="btn btn-default" name="hdfactures_banner_action" value="remove">Supprimer le bandeau</button>
                </form>
            </div>
            <script>
                (() => {
                    const input = document.getElementById("hdfactures-banner-image");
                    const choose = document.getElementById("hdfactures-banner-choose");
                    const filename = document.getElementById("hdfactures-banner-filename");
                    const updateFilename = () => {
                        filename.textContent = input.files.length ? "Fichier sélectionné : " + input.files[0].name : "";
                    };
                    choose.addEventListener("click", () => input.click());
                    input.addEventListener("change", updateFilename);
                    updateFilename();
                })();
            </script>';
    }

    private function renderCustomerComment(Order $order): string
    {
        if (!Configuration::get(self::COMMENT, null, null, (int) $order->id_shop)) {
            return '';
        }

        foreach (Message::getMessagesByOrderId((int) $order->id) ?: [] as $message) {
            if ((int) $message['id_customer'] !== (int) $order->id_customer
                || (int) $message['id_employee'] !== 0
                || (int) $message['private'] !== 0
                || (int) $message['id_cart'] !== (int) $order->id_cart
            ) {
                continue;
            }

            $text = trim((string) $message['message']);
            if ($text !== '') {
                return '<p>message client: ' . nl2br(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false) . '</p>';
            }
        }

        return '';
    }

    public function hookDisplayPDFInvoice(array $params): string
    {
        $invoice = $params['object'] ?? null;
        if (!$invoice instanceof OrderInvoice) {
            return '';
        }

        $order = new Order((int) $invoice->id_order);
        if (!Validate::isLoadedObject($order)) {
            return '';
        }

        $content = $this->renderCustomerComment($order);
        $path = $this->imagePath($this->selection((int) $order->id_shop));
        if ($path !== null) {
            $content .= sprintf(
                '<p style="text-align:center;"><img src="%s" width="620" alt="" /></p>',
                $this->escape($path)
            );
        }

        return $content;
    }
}
