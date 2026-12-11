<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

/** Respaldo del webhook: el navegador del comprador pregunta cómo va el pago. */
class AeroPayStatusModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    public function postProcess()
    {
        header('Content-Type: application/json');

        $charge = AeroPayCharge::findByCart((int) Tools::getValue('id_cart'));
        $order = $charge ? new Order((int) $charge['id_order']) : null;

        if (!$order || !hash_equals((string) $order->secure_key, (string) Tools::getValue('key'))) {
            http_response_code(404);
            exit(json_encode(['status' => 'unknown']));
        }

        $status = $charge['status'];

        if ($status === 'pending') {
            $result = $this->module->api()->getQr($charge['qr_id']);
            $remote = $result['ok'] && isset($result['data']['status']) ? $result['data']['status'] : '';

            if ($remote === 'paid') {
                $this->module->markPaid($charge);
                $status = 'paid';
            } elseif ($remote === 'cancelled' || $remote === 'expired') {
                $this->module->markCancelled($charge);
                $status = 'cancelled';
            }
        }

        exit(json_encode(['status' => $status]));
    }
}
