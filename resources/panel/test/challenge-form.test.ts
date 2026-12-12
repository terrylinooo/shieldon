// The code the self-hosted CAPTCHA drivers share (src/Core/Captcha/scripts/
// challenge-form.js). The drivers' tests cover it through them; these
// cover what they do not reach.
import { afterEach, describe, expect, it } from 'vitest';
import { challengeForm, navigate } from '../../../src/Core/Captcha/scripts/challenge-form.js';

afterEach(() => {
  document.body.innerHTML = '';
  window.location.hash = '';
});

describe('challengeForm', () => {
  it('goes to another page through the browser by default', () => {
    navigate('#elsewhere');

    expect(window.location.hash).toBe('#elsewhere');
  });

  it('refreshes outside a form by loading this page again', () => {
    document.body.innerHTML = '<div id="captcha"></div>';
    const visited: string[] = [];

    challengeForm(document.getElementById('captcha') as HTMLElement, (url) => visited.push(url)).refresh();

    expect(visited).toEqual([window.location.href]);
  });

  it('uses the browser when no navigation is passed', () => {
    // A path on this site, here the page itself with a fragment, which jsdom can go to.
    document.body.innerHTML = `<form><input type="hidden" name="return" value="${window.location.pathname}#back"><div id="captcha"></div></form>`;

    challengeForm(document.getElementById('captcha') as HTMLElement).refresh();

    expect(window.location.hash).toBe('#back');
  });

  it('leaves the status alone without a status line, and does nothing to send outside a form', () => {
    document.body.innerHTML = '<div id="captcha" data-done="Done"></div>';
    const form = challengeForm(document.getElementById('captcha') as HTMLElement);

    expect(() => {
      form.say('text');
      form.finish();
      form.fail();
    }).not.toThrow();
  });
});
