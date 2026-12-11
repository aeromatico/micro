<?php

if (!defined('_PS_VERSION_')) {
    exit;
}

/** Aviso de pago de Aero, firmado con HMAC-SHA256 del cuerpo. */
class AeroPayWebhookModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    public function postProcess()
    {
        $secret = (string) Configuration::get('AEROPAY_WEBHOOK_SECRET');
        $body = (string) Tools::file_get_contents('php://input');
        $signature = isset($_SERVER['HTTP_X_PAY_SIGNATURE']) ? (string) $_SERVER['HTTP_X_PAY_SIGNATURE'] : '';

        if ($secret === '' || !hash_equals('sha256=' . hash_hmac('sha256', $body, $secret), $signature)) {
            $this->reply(401, 'invalid_signature');
        }

        $payload = json_decode($body, true);
        if (empty($payload['data']['id']) || empty($payload['event'])) {
            $this->reply(422, 'invalid_payload');
        }

        $charge = AeroPayCharge::findByQr($payload['data']['id']);

        // Otra tienda con la misma cuenta, u otro canal: no es un error.
        if (!$charge) {
            $this->reply(200, 'ignored');
        }

        if ($payload['event'] === 'qr.paid') {
            $this->module->markPaid($charge);
        } elseif ($payload['event'] === 'qr.cancelled' || $payload['event'] === 'qr.expired') {
            $this->module->markCancelled($charge);
        }

        $this->reply(200, 'ok');
    }

    private function reply($code, $status)
    {
        http_response_code($code);
        header('Content-Type: application/json');
        exit(json_encode(['status' => $status]));
    }
}
