<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use Illuminate\Contracts\Translation\Translator;
use Illuminate\Contracts\Validation\Factory as Validation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Shieldon\Core\Branding\InvalidLogo;
use Shieldon\Core\Branding\Logo;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Laravel\Audit\AuditTrail;
use Shieldon\Laravel\Enums\AuditEvent;
use Shieldon\Laravel\Storage\LogoStore;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The panel's custom logo: shieldon.panel.logo serves it, and
 * shieldon.panel.api.logo.* replace it or bring the default back, each
 * answering with PanelLogo::state(). Both changes go into the audit log.
 */
final readonly class LogoController
{
    /**
     * Served logos run nothing: an SVG opened at this address directly is
     * sandboxed and may load nothing, and nosniff keeps any logo from
     * being read as another type.
     */
    public const CSP = "default-src 'none'; style-src 'unsafe-inline'; sandbox";

    public function __construct(
        private LogoStore $store,
        private PanelLogo $panel,
        private AuditTrail $audit,
    ) {}

    /**
     * GET logo?v=version: the uploaded logo, cached for good when the URL
     * names its current version.
     */
    public function show(Request $request): Response
    {
        $logo = $this->store->get() ?? throw new NotFoundHttpException;

        return new Response($logo->bytes, 200, [
            'Content-Type' => $logo->mimeType(),
            'Content-Disposition' => sprintf('inline; filename="logo.%s"', $logo->format->value),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => self::CSP,
            'Cache-Control' => $request->query('v') === $logo->version() ? 'private, max-age=31536000, immutable' : 'private, no-cache',
        ]);
    }

    /**
     * POST logo, multipart, the file under "logo". The file is judged by
     * its content (Logo::fromBytes()); a refusal answers 422 with a
     * message in the app's locale under "logo".
     */
    public function store(Request $request, Validation $validation, Translator $translator, Clock $clock): JsonResponse
    {
        $validation->make($request->all(), ['logo' => ['required', 'file']])->validate();

        /** @var UploadedFile $file The "file" rule above makes it one. */
        $file = $request->file('logo');

        // One byte past the limit is enough to refuse a larger file.
        $bytes = (string) file_get_contents($file->getPathname(), false, null, 0, Logo::MAX_BYTES + 1);

        try {
            $logo = Logo::fromBytes($bytes);
        } catch (InvalidLogo $e) {
            throw ValidationException::withMessages([
                'logo' => $translator->get('shieldon::panel.logo_'.$e->problem->value, ['max' => intdiv(Logo::MAX_BYTES, 1024)]),
            ]);
        }

        $this->store->put($logo, $clock->now()->getTimestamp());
        $this->audit->record($request, AuditEvent::LogoUpdated, after: ['format' => $logo->format->value, 'bytes' => strlen($logo->bytes)]);

        return new JsonResponse($this->panel->state());
    }

    /**
     * DELETE logo: back to shieldon.panel.logo or Shieldon's own.
     */
    public function destroy(Request $request): JsonResponse
    {
        $this->store->forget();
        $this->audit->record($request, AuditEvent::LogoDeleted);

        return new JsonResponse($this->panel->state());
    }
}
