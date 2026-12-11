<?php
/**
 * Aero Pay para PrestaShop: cobro con QR bancario boliviano.
 *
 * Version: 1.0.0
 * Author: Aero
 * License: GPL-2.0+
 */

if (!defined('_PS_VERSION_')) {
    exit;
}

require_once __DIR__ . '/classes/AeroPayApi.php';
require_once __DIR__ . '/classes/AeroPayCharge.php';

use PrestaShop\PrestaShop\Core\Payment\PaymentOption;

class AeroPay extends PaymentModule
{
    /** Claves de configuración => valor inicial */
    const SETTINGS = [
        'AEROPAY_STORE_NAME'      => '',
        'AEROPAY_API_URL'         => 'https://market.com.bo',
        'AEROPAY_API_KEY'         => '',
        'AEROPAY_WEBHOOK_SECRET'  => '',
        'AEROPAY_BANK_ACCOUNT_ID' => '',
        'AEROPAY_DUE_DAYS'        => '1',
    ];

    /** Campos que no se devuelven al formulario: vacío = conservar el actual */
    const SECRETS = ['AEROPAY_API_KEY', 'AEROPAY_WEBHOOK_SECRET'];

    public function __construct()
    {
        $this->name = 'aeropay';
        $this->tab = 'payments_gateways';
        $this->version = '1.0.0';
        $this->author = 'Aero';
        $this->bootstrap = true;
        $this->currencies = true;
        $this->currencies_mode = 'checkbox';
        $this->controllers = ['validation', 'pay', 'status', 'webhook'];
        $this->ps_versions_compliancy = ['min' => '1.7.6.0', 'max' => _PS_VERSION_];

        parent::__construct();

        $this->displayName = 'Aero Pay (QR bancario)';
        $this->description = 'Cobra con QR bancario boliviano usando tu cuenta de Aero Pay.';
    }

    public function install()
    {
        if (!parent::install()
            || !$this->registerHook('paymentOptions')
            || !AeroPayCharge::createTable()
            || !$this->createPendingState()) {
            return false;
        }

        foreach (self::SETTINGS as $key => $default) {
            if (Configuration::get($key) === false) {
                Configuration::updateValue($key, $key === 'AEROPAY_STORE_NAME' ? Configuration::get('PS_SHOP_NAME') : $default);
            }
        }

        return true;
    }

    public function uninstall()
    {
        // La tabla y el estado de pedido se conservan: hay pedidos que los usan.
        foreach (array_keys(self::SETTINGS) as $key) {
            Configuration::deleteByName($key);
        }

        return parent::uninstall();
    }

    private function createPendingState()
    {
        $current = (int) Configuration::get('AEROPAY_OS_PENDING');
        if ($current && Validate::isLoadedObject(new OrderState($current))) {
            return true;
        }

        $state = new OrderState();
        $state->module_name = $this->name;
        $state->color = '#4169E1';
        $state->logable = false;
        $state->paid = false;
        $state->invoice = false;
        $state->send_email = false;
        $state->unremovable = false;
        $state->name = [];
        foreach (Language::getLanguages(false) as $language) {
            $state->name[$language['id_lang']] = 'Esperando pago con QR';
        }

        return $state->add() && Configuration::updateValue('AEROPAY_OS_PENDING', (int) $state->id);
    }

    public function isConfigured()
    {
        return Configuration::get('AEROPAY_API_URL') && Configuration::get('AEROPAY_API_KEY');
    }

    public function api()
    {
        return new AeroPayApi((string) Configuration::get('AEROPAY_API_URL'), (string) Configuration::get('AEROPAY_API_KEY'));
    }

    public function hookPaymentOptions($params)
    {
        $currency = new Currency((int) $params['cart']->id_currency);

        if (!$this->active || !$this->isConfigured() || $currency->iso_code !== 'BOB') {
            return [];
        }

        $option = new PaymentOption();
        $option->setModuleName($this->name)
            ->setCallToActionText('Pago con QR')
            ->setAction($this->context->link->getModuleLink($this->name, 'validation', [], true))
            ->setAdditionalInformation('<p>Escanea el QR con tu app bancaria para pagar. La confirmación es automática.</p>');

        return [$option];
    }

    /** Cuerpo del cobro que se manda a Aero para un carrito. */
    public function chargePayload(Cart $cart)
    {
        $store = trim((string) Configuration::get('AEROPAY_STORE_NAME')) ?: (string) Configuration::get('PS_SHOP_NAME');
        $store = html_entity_decode($store, ENT_QUOTES, 'UTF-8');
        $shopUrl = $this->context->shop->getBaseURL(true);
        $returnUrl = $this->context->link->getModuleLink($this->name, 'pay', ['id_cart' => (int) $cart->id, 'key' => $cart->secure_key], true);
        $dueDays = max(0, (int) Configuration::get('AEROPAY_DUE_DAYS'));

        $payload = [
            'amount'              => (float) Tools::ps_round($cart->getOrderTotal(true, Cart::BOTH), 2),
            'amount_includes_tax' => true,
            'currency'            => 'BOB',
            'description'         => Tools::substr('Carrito #' . (int) $cart->id . ' - ' . $store, 0, 200),
            // El prefijo por tienda evita que dos tiendas con la misma cuenta repitan referencia.
            'external_reference'  => 'PS-' . substr(md5($shopUrl), 0, 6) . '-' . (int) $cart->id,
            'source_name'         => Tools::substr($store, 0, 100),
            'source_url'          => $shopUrl,
            'callback_url'        => $this->context->link->getModuleLink($this->name, 'webhook', [], true),
            'return_url'          => $returnUrl,
            'cancel_url'          => $returnUrl,
            'single_use'          => true,
            'due_date'            => (new DateTime('now', new DateTimeZone('America/La_Paz')))
                ->modify('+' . $dueDays . ' days')->format('Y-m-d'),
        ];

        if ((int) Configuration::get('AEROPAY_BANK_ACCOUNT_ID') > 0) {
            $payload['bank_account_id'] = (int) Configuration::get('AEROPAY_BANK_ACCOUNT_ID');
        }

        return $payload;
    }

    /**
     * Marca el pedido como pagado una sola vez: el webhook y la consulta desde
     * el navegador pueden llegar a la vez y solo gana quien cambia la fila.
     */
    public function markPaid(array $charge)
    {
        if (AeroPayCharge::claim((int) $charge['qr_id'], 'paid', ['paid'])) {
            $this->changeOrderState((int) $charge['id_order'], (int) Configuration::get('PS_OS_PAYMENT'));
        }
    }

    public function markCancelled(array $charge)
    {
        if (!AeroPayCharge::claim((int) $charge['qr_id'], 'cancelled', ['paid', 'cancelled'])) {
            return;
        }

        $order = new Order((int) $charge['id_order']);
        // Si el comercio ya lo movió a otro estado, no se toca.
        if ((int) $order->current_state === (int) Configuration::get('AEROPAY_OS_PENDING')) {
            $this->changeOrderState((int) $order->id, (int) Configuration::get('PS_OS_CANCELED'));
        }
    }

    private function changeOrderState($idOrder, $idState)
    {
        $order = new Order($idOrder);
        if (!Validate::isLoadedObject($order) || (int) $order->current_state === $idState) {
            return;
        }

        $history = new OrderHistory();
        $history->id_order = $idOrder;
        $history->changeIdOrderState($idState, $order, true);
        $history->addWithemail(true);
    }

    public function getContent()
    {
        $output = '';

        if (Tools::isSubmit('submitAeroPay')) {
            foreach (array_keys(self::SETTINGS) as $key) {
                $value = trim((string) Tools::getValue($key));
                if ($value === '' && in_array($key, self::SECRETS, true)) {
                    continue;
                }
                Configuration::updateValue($key, $key === 'AEROPAY_API_URL' ? rtrim($value, '/') : $value);
            }
            $output .= $this->displayConfirmation('Configuración guardada.');
        }

        $currency = Currency::getIdByIsoCode('BOB');
        if (!$currency) {
            $output .= $this->displayWarning('Tu tienda no tiene la moneda BOB. Aero Pay solo cobra en bolivianos.');
        }

        return $output . $this->renderForm();
    }

    private function renderForm()
    {
        $text = function ($name, $label, $desc, $type = 'text') {
            return ['type' => $type, 'name' => $name, 'label' => $label, 'desc' => $desc];
        };

        $form = ['form' => [
            'legend' => ['title' => 'Aero Pay', 'icon' => 'icon-qrcode'],
            'input'  => [
                $text('AEROPAY_STORE_NAME', 'Nombre de esta tienda', 'Así verás en Aero Pay de qué tienda vino cada pago.'),
                $text('AEROPAY_API_URL', 'URL de la API', 'Sin /api al final. Normalmente https://market.com.bo'),
                $text('AEROPAY_API_KEY', 'API key', $this->secretHint('AEROPAY_API_KEY', 'En Aero: Pagos → API Tokens.'), 'password'),
                $text('AEROPAY_WEBHOOK_SECRET', 'Secreto del webhook', $this->secretHint('AEROPAY_WEBHOOK_SECRET', 'En Aero: Pagos → Cuentas bancarias → tu cuenta → Webhooks → Generar secreto.'), 'password'),
                $text('AEROPAY_BANK_ACCOUNT_ID', 'Cuenta bancaria (opcional)', 'ID de la cuenta en Aero. Vacío = tu cuenta de producción principal.'),
                $text('AEROPAY_DUE_DAYS', 'Días de vigencia del cobro', 'El QR vale hasta el final de ese día (hora de Bolivia). 0 = solo hoy.'),
            ],
            'submit' => ['title' => 'Guardar'],
        ]];

        $helper = new HelperForm();
        $helper->module = $this;
        $helper->submit_action = 'submitAeroPay';
        $helper->currentIndex = $this->context->link->getAdminLink('AdminModules', false) . '&configure=' . $this->name;
        $helper->token = Tools::getAdminTokenLite('AdminModules');
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');

        foreach (array_keys(self::SETTINGS) as $key) {
            $helper->fields_value[$key] = in_array($key, self::SECRETS, true) ? '' : Configuration::get($key);
        }

        return $helper->generateForm([$form]);
    }

    private function secretHint($key, $hint)
    {
        return Configuration::get($key) ? 'Ya está guardado; déjalo vacío para conservarlo. ' . $hint : $hint;
    }
}
