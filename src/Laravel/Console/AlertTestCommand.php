<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Debug\ExceptionHandler;
use InvalidArgumentException;
use Shieldon\Core\Alerts\AlertFailed;
use Shieldon\Core\Alerts\InvalidAlertSetting;
use Shieldon\Laravel\Notifications\AlertNotifier;
use Shieldon\Laravel\Notifications\AlertRoutes;

/**
 * Sends a test alert to every route of shieldon.notifications, now,
 * without the queue or the throttle, and says how each went.
 *
 * A failure is shown as Core describes it: the service's answer for
 * Slack, Discord and Telegram ("Telegram answered with HTTP 400: Bad
 * Request: chat not found"), the setting at fault for a malformed one,
 * and only the class of any other exception (a mail transport's, a
 * channel of your own), which goes to the application's log in full.
 * Webhook URLs and bot tokens are never shown. A throttle setting out of
 * range fails it too: the test skips the throttle, but every real alert
 * would fail on it.
 */
final class AlertTestCommand extends Command
{
    /** @var string */
    protected $signature = 'shieldon:alert-test';

    /** @var string */
    protected $description = 'Send a test alert to every route in shieldon.notifications and report each one';

    public function handle(AlertNotifier $notifier, ExceptionHandler $exceptions): int
    {
        try {
            $notifier->throttle();
            $results = $notifier->test();
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        if ($results === []) {
            $this->components->warn('No route is set in shieldon.notifications.routes; nothing was sent.');

            return self::FAILURE;
        }

        $failed = false;

        foreach ($results as $channel => $failure) {
            if ($failure === null) {
                $this->components->twoColumnDetail($channel, '<fg=green;options=bold>SENT</>');

                continue;
            }

            $failed = true;
            $detail = AlertRoutes::describe($failure);

            // Core's own messages say all there is; anything else may quote
            // a secret, so its message goes to the log only.
            if (! $failure instanceof AlertFailed && ! $failure instanceof InvalidAlertSetting) {
                $exceptions->report($failure);
                $detail .= ', see the application log';
            }

            $this->components->twoColumnDetail(sprintf('%s <fg=gray>%s</>', $channel, $detail), '<fg=red;options=bold>FAIL</>');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
