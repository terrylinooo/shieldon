import { renderHook, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { LogoState } from '../src/api/types';
import { useBrand } from '../src/brand';
import { dashboard, fakeFetch, renderPanel } from './helpers';

const custom: LogoState = { url: '/shieldon/logo?v=abc', custom: true, max_bytes: 1024 };
const none: LogoState = { url: null, custom: false, max_bytes: 1024 };

let created: string[];
let revoked: string[];

beforeEach(() => {
  created = [];
  revoked = [];
  // jsdom has no blob: URLs.
  Object.defineProperty(URL, 'createObjectURL', {
    configurable: true,
    value: (file: File) => {
      const url = `blob:preview/${file.name}/${created.length}`;
      created.push(url);
      return url;
    },
  });
  Object.defineProperty(URL, 'revokeObjectURL', {
    configurable: true,
    value: (url: string) => {
      revoked.push(url);
    },
  });
});

afterEach(() => {
  vi.unstubAllGlobals();
});

function settingsApi(handlers: Parameters<typeof fakeFetch>[0] = {}) {
  return fakeFetch({ 'GET /shieldon/api/settings': { body: { settings: [] } }, ...handlers });
}

function card(): HTMLElement {
  return screen.getByRole('heading', { name: 'Logo' }).closest('section') as HTMLElement;
}

function file(name: string, size: number, type: string): File {
  return new File(['x'.repeat(size)], name, { type });
}

describe('the logo at the top left', () => {
  it('shows an uploaded or configured logo as an image named after the app', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { body: dashboard } });
    await renderPanel('/', fetcher, 'en', { appName: 'Acme Store', logo: custom });

    const link = within(screen.getByRole('complementary')).getByRole('link', { name: 'Acme Store' });
    const image = within(link).getByRole('img', { name: 'Acme Store' });

    expect(image).toHaveAttribute('src', '/shieldon/logo?v=abc');
    expect(image.tagName).toBe('IMG');
    // A fixed height takes a logo of any shape, even an SVG with no size of its own.
    expect(image).toHaveClass('h-10', 'w-auto', 'object-contain');
    expect(image.parentElement).toHaveClass('h-10');
    expect(link.querySelector('svg')).toBeNull();
  });

  it('shows the Shieldon logo, bundled with the panel, without one', async () => {
    const { fetcher } = fakeFetch({ 'GET /shieldon/api/dashboard': { body: dashboard } });
    await renderPanel('/', fetcher, 'en', { appName: 'Acme Store', logo: none });

    const link = within(screen.getByRole('complementary')).getByRole('link', { name: 'Shieldon' });
    const image = within(link).getByRole('img', { name: 'Shieldon' });

    // The vector logo, imported through Vite, so it ships with the built
    // assets as a file of its own: no outside URL and no data: URL.
    expect(image).toHaveAttribute('src', expect.stringMatching(/shieldon-logo[^/]*\.svg/) as string);
    expect(image.getAttribute('src')).not.toMatch(/^((https?:)?\/\/|data:)/);
    // The same box as a custom logo, so both line up alike.
    expect(image).toHaveClass('h-10', 'w-auto', 'object-contain');
    expect(image.parentElement).toHaveClass('h-10');
    // The logo carries the wordmark: no separate name beside it.
    expect(link).toHaveTextContent('');
    expect(link.querySelector('svg')).toBeNull();
  });

  it('needs a BrandProvider', () => {
    vi.spyOn(console, 'error').mockImplementation(() => undefined);

    expect(() => renderHook(() => useBrand())).toThrow('useBrand() needs a <BrandProvider>.');
  });
});

describe('the logo card on the Settings screen', () => {
  it('says which logo is in use', async () => {
    const cases: [LogoState, string][] = [
      [none, 'Shieldon’s own logo'],
      [{ ...none, url: 'https://cdn.example.com/logo.png' }, 'Set in config/shieldon.php'],
      [custom, 'Uploaded here'],
    ];

    for (const [logo, source] of cases) {
      const { fetcher } = settingsApi();
      const { unmount } = await renderPanel('/settings', fetcher, 'en', { logo });

      const figure = within(card()).getByRole('figure');
      expect(figure).toHaveTextContent(`Current logo${source}`);
      expect(within(card()).getByLabelText('Image file')).toHaveAccessibleDescription(
        'PNG, JPEG, WebP or SVG, up to 1 KB. Judged by its content, not its name.',
      );
      expect(within(card()).queryByRole('button', { name: 'Restore the default logo' }) !== null).toBe(logo.custom);
      expect(within(card()).getByRole('button', { name: 'Use this logo' })).toBeDisabled();

      if (logo.url === null) {
        const image = within(figure).getByRole('img', { name: 'Shieldon' });
        expect(image).toHaveAttribute('src', expect.stringMatching(/shieldon-logo[^/]*\.svg/) as string);
        expect(image).toHaveClass('h-10');
      } else {
        expect(within(figure).getByRole('img', { name: 'Acme' })).toHaveAttribute('src', logo.url);
      }

      unmount();
    }

    await waitFor(() => {
      expect(screen.queryByRole('heading', { name: 'Logo' })).toBeNull();
    });
  });

  it('previews the chosen file, uploads it and shows it at the top left', async () => {
    const saved: LogoState = { url: '/shieldon/logo?v=new', custom: true, max_bytes: 1024 };
    const { fetcher, calls } = settingsApi({ 'POST /shieldon/api/logo': { body: saved } });
    await renderPanel('/settings', fetcher, 'en', { logo: none });

    const input = within(card()).getByLabelText('Image file');
    expect(input).toHaveAttribute('accept', expect.stringContaining('image/svg+xml') as string);

    await userEvent.upload(input, file('first.png', 10, 'image/png'));
    await userEvent.upload(input, file('logo.svg', 20, 'image/svg+xml'));

    const figure = within(card()).getByRole('figure');
    expect(within(figure).getByRole('img', { name: 'Acme' })).toHaveAttribute('src', 'blob:preview/logo.svg/1');
    expect(figure).toHaveTextContent('Preview, not saved yet');
    expect(figure).not.toHaveTextContent('Current logo');
    // The first preview is let go once another file is chosen.
    expect(revoked).toEqual(['blob:preview/first.png/0']);

    await userEvent.click(within(card()).getByRole('button', { name: 'Use this logo' }));

    expect(await within(card()).findByRole('status')).toHaveTextContent('Logo saved. It now shows at the top left.');
    const sent = calls.find((call) => call.method === 'POST');
    expect(sent?.url.pathname).toBe('/shieldon/api/logo');
    expect((sent?.body as FormData).get('logo')).toMatchObject({ name: 'logo.svg' });

    const top = within(screen.getByRole('complementary')).getByRole('link', { name: 'Acme' });
    expect(within(top).getByRole('img')).toHaveAttribute('src', '/shieldon/logo?v=new');
    expect(within(card()).getByRole('figure')).toHaveTextContent('Current logoUploaded here');
    expect(revoked).toContain('blob:preview/logo.svg/1');
    expect(within(card()).getByLabelText('Image file')).toHaveValue('');
    expect(within(card()).getByRole('button', { name: 'Use this logo' })).toBeDisabled();
  });

  it('drops the chosen file on cancel, or when the choice is cancelled', async () => {
    const { fetcher } = settingsApi();
    await renderPanel('/settings', fetcher, 'en', { logo: custom });

    const input = within(card()).getByLabelText('Image file');
    await userEvent.upload(input, file('logo.webp', 10, 'image/webp'));
    await userEvent.click(within(card()).getByRole('button', { name: 'Cancel' }));

    expect(within(card()).getByRole('figure')).toHaveTextContent('Current logoUploaded here');
    expect(within(card()).queryByRole('button', { name: 'Cancel' })).toBeNull();

    await userEvent.upload(within(card()).getByLabelText('Image file'), file('logo.webp', 10, 'image/webp'));
    await userEvent.upload(within(card()).getByLabelText('Image file'), []);

    expect(within(card()).getByRole('figure')).toHaveTextContent('Current logoUploaded here');
    expect(within(card()).getByRole('button', { name: 'Use this logo' })).toBeDisabled();
  });

  it('refuses a file over the limit before uploading it', async () => {
    const { fetcher, calls } = settingsApi();
    await renderPanel('/settings', fetcher, 'en', { logo: none });

    const input = within(card()).getByLabelText('Image file');
    await userEvent.upload(input, file('huge.png', 1025, 'image/png'));

    expect(input).toHaveAttribute('aria-invalid', 'true');
    expect(input).toHaveAccessibleDescription(/This file is larger than 1 KB\./);
    expect(within(card()).getByRole('button', { name: 'Use this logo' })).toBeDisabled();
    expect(created).toEqual([]);
    expect(calls.some((call) => call.method === 'POST')).toBe(false);
  });

  it('shows the reason the server refused the file next to the field', async () => {
    const { fetcher } = settingsApi({
      'POST /shieldon/api/logo': {
        status: 422,
        body: { message: 'Invalid.', errors: { logo: ['The logo must be a PNG, JPEG, WebP or SVG image.'] } },
      },
    });
    await renderPanel('/settings', fetcher, 'en', { logo: none });

    const input = within(card()).getByLabelText('Image file');
    await userEvent.upload(input, file('logo.png', 10, 'image/png'));
    await userEvent.click(within(card()).getByRole('button', { name: 'Use this logo' }));

    await waitFor(() => {
      expect(input).toHaveAccessibleDescription(/The logo must be a PNG, JPEG, WebP or SVG image\./);
    });
    expect(input).toHaveAttribute('aria-invalid', 'true');
    // The chosen file stays, so it can be swapped for another.
    expect(within(card()).getByRole('figure')).toHaveTextContent('Preview, not saved yet');

    // Choosing another file clears the refusal.
    await userEvent.upload(input, file('other.png', 10, 'image/png'));
    expect(input).toHaveAttribute('aria-invalid', 'false');
  });

  it('shows a refusal without a field message, and other failures, as such', async () => {
    let answer: { status: number; body: unknown } = { status: 422, body: { message: 'The given data was invalid.' } };
    const { fetcher } = settingsApi({ 'POST /shieldon/api/logo': () => answer });
    await renderPanel('/settings', fetcher, 'en', { logo: none });

    const input = within(card()).getByLabelText('Image file');
    await userEvent.upload(input, file('logo.png', 10, 'image/png'));
    await userEvent.click(within(card()).getByRole('button', { name: 'Use this logo' }));

    await waitFor(() => {
      expect(input).toHaveAccessibleDescription(/The given data was invalid\./);
    });

    answer = { status: 500, body: { message: 'Server Error' } };
    await userEvent.click(within(card()).getByRole('button', { name: 'Use this logo' }));

    expect(await within(card()).findByRole('alert')).toHaveTextContent('Server Error');
  });

  it('brings the default logo back', async () => {
    const { fetcher, calls } = settingsApi({ 'DELETE /shieldon/api/logo': { body: none } });
    await renderPanel('/settings', fetcher, 'en', { logo: custom });

    await userEvent.click(within(card()).getByRole('button', { name: 'Restore the default logo' }));

    expect(await within(card()).findByRole('status')).toHaveTextContent('The default logo is back.');
    expect(calls.some((call) => call.method === 'DELETE')).toBe(true);
    const top = within(screen.getByRole('complementary')).getByRole('link', { name: 'Shieldon' });
    expect(within(top).getByRole('img', { name: 'Shieldon' })).toHaveAttribute(
      'src',
      expect.stringMatching(/shieldon-logo[^/]*\.svg/) as string,
    );
    const figure = within(card()).getByRole('figure');
    expect(figure).toHaveTextContent('Current logoShieldon’s own logo');
    expect(within(figure).getByRole('img', { name: 'Shieldon' })).toBeInTheDocument();
    expect(within(card()).queryByRole('button', { name: 'Restore the default logo' })).toBeNull();
  });

  it('says when the default logo could not be brought back', async () => {
    const { fetcher } = settingsApi({ 'DELETE /shieldon/api/logo': { status: 403, body: { message: 'Forbidden' } } });
    await renderPanel('/settings', fetcher, 'en', { logo: custom });

    await userEvent.click(within(card()).getByRole('button', { name: 'Restore the default logo' }));

    expect(await within(card()).findByRole('alert')).toHaveTextContent('You do not have permission to do this.');
    expect(within(card()).getByRole('figure')).toHaveTextContent('Uploaded here');
  });

  it('speaks the app locale', async () => {
    const { fetcher } = settingsApi();
    await renderPanel('/settings', fetcher, 'zh_TW', { logo: none });

    expect(screen.getByRole('heading', { name: 'Logo' })).toBeInTheDocument();
    expect(screen.getByLabelText('圖片檔案')).toHaveAccessibleDescription(/最大 1 KB/);
  });
});
