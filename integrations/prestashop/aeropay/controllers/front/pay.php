<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

/** Página con el QR; se consulta sola hasta que el pago se confirma. */
class AeroPayPayModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    private $charge;
    private $order;

    public function initContent()
    {
        parent::initContent();

        $idCart = (int) Tools::getValue('id_cart');
        $this->charge = AeroPayCharge::findByCart($idCart);
        $this->order = $this->charge ? new Order((int) $this->charge['id_order']) : null;

        // La clave secreta del pedido hace de contraseña de esta página.
        if (!$this->order || !hash_equals((string) $this->order->secure_key, (string) Tools::getValue('key'))) {
            Tools::redirect($this->context->link->getPageLink('index', true));
        }

        $key = $this->order->secure_key;
        $confirmation = $this->context->link->getPageLink('order-confirmation', true, null, [
            'id_cart'   => $idCart,
            'id_module' => (int) $this->module->id,
            'id_order'  => (int) $this->order->id,
            'key'       => $key,
        ]);

        if ($this->charge['status'] === 'paid') {
            Tools::redirect($confirmation);
        }

        Media::addJsDef(['aeroPay' => [
            'statusUrl'   => $this->context->link->getModuleLink('aeropay', 'status', ['id_cart' => $idCart, 'key' => $key], true),
            'redirectUrl' => $confirmation,
        ]]);

        $this->context->smarty->assign([
            'aeropay_image'     => $this->module->api()->imageUrl($this->charge['reference']),
            'aeropay_redirect'  => $this->charge['redirect_url'],
            'aeropay_cancelled' => $this->charge['status'] === 'cancelled',
            'aeropay_total'     => $this->context->getCurrentLocale()->formatPrice($this->order->total_paid, (new Currency((int) $this->order->id_currency))->iso_code),
            'aeropay_reference' => $this->order->reference,
        ]);

        $this->setTemplate('module:aeropay/views/templates/front/pay.tpl');
    }

    public function setMedia()
    {
        parent::setMedia();

        $this->registerStylesheet('module-aeropay', 'modules/aeropay/views/css/aeropay.css');
        $this->registerJavascript('module-aeropay', 'modules/aeropay/views/js/aeropay.js', ['position' => 'bottom']);
    }
}
