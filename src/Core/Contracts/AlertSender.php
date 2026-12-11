<?php

declare(strict_types=1);

namespace Shieldon\Core\Contracts;

use Shieldon\Core\Alerts\Alert;
use Shieldon\Core\Alerts\AlertFailed;

/**
 * Delivers an alert to administrators through one channel: a Slack or
 * Discord webhook, a Telegram chat, or anything of your own.
 *
 * Core ships senders for Slack, Discord and Telegram on any PSR-18 client.
 * A sender runs while the request that caused the alert waits, so it
 * bounds its work with a short timeout. Channel secrets (webhook URLs, bot
 * tokens) never appear in what it throws.
 */
interface AlertSender
{
    /**
     * @throws AlertFailed when the channel could not be reached or refused the alert.
     */
    public function send(Alert $alert): void;
}
