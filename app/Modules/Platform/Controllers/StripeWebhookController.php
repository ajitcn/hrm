<?php

namespace App\Modules\Platform\Controllers;

use App\Controllers\BaseController;
use App\Modules\Platform\Services\StripeSubscriptions;
use DomainException;
use JsonException;

final class StripeWebhookController extends BaseController
{
    public function receive()
    {
        $secret = StripeSubscriptions::webhookSecret();
        if ($secret === null) {
            return $this->response->setStatusCode(404);
        }
        try {
            (new StripeSubscriptions(db_connect()))->receive(
                $this->request->getBody(), $this->request->getHeaderLine('Stripe-Signature'), $secret, StripeSubscriptions::live(), time(),
            );
        } catch (DomainException | JsonException) {
            return $this->response->setStatusCode(400)->setBody('Invalid subscription event.');
        }
        return $this->response->setStatusCode(204);
    }
}
