<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

/** Al confirmar el checkout: crea el cobro en Aero y después el pedido. */
class AeroPayValidationModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    public function postProcess()
    {
        $cart = $this->context->cart;
        $customer = new Customer((int) $cart->id_customer);
        $currency = new Currency((int) $cart->id_currency);

        if (!$this->module->active || !$this->module->isConfigured() || $currency->iso_code !== 'BOB'
            || !$cart->id_address_delivery || !$cart->id_address_invoice
            || !Validate::isLoadedObject($customer) || !$cart->nbProducts() || $cart->orderExists()) {
            Tools::redirect($this->context->link->getPageLink('order', true));
        }

        $payload = $this->module->chargePayload($cart);
        $result = $this->module->api()->createQr($payload);

        if (!$result['ok'] || empty($result['data']['id'])) {
            PrestaShopLogger::addLog('Aero Pay: no se pudo crear el cobro: ' . $result['error'], 3, null, 'Cart', (int) $cart->id, true);
            $this->errors[] = 'No se pudo generar el QR de cobro. Intenta de nuevo en unos minutos.';
            $this->redirectWithNotifications($this->context->link->getPageLink('order', true));
        }

        $this->module->validateOrder(
            (int) $cart->id,
            (int) Configuration::get('AEROPAY_OS_PENDING'),
            $payload['amount'],
            $this->module->displayName,
            null,
            [],
            (int) $cart->id_currency,
            false,
            $customer->secure_key
        );

        AeroPayCharge::add($result['data'], $cart->id, $this->module->currentOrder);

        // PayPal y cripto no tienen QR: se paga en el sitio del proveedor.
        if (!empty($result['data']['redirect_url'])) {
            Tools::redirect($result['data']['redirect_url']);
        }

        Tools::redirect($this->context->link->getModuleLink('aeropay', 'pay', ['id_cart' => (int) $cart->id, 'key' => $customer->secure_key], true));
    }
}
