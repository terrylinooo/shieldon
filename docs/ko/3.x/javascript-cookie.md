# JavaScript 쿠키

[전체 문서](README.md)

`CookieFilter`는 JavaScript를 실행하지 않는 클라이언트에 챌린지를 부여합니다. 이 페이지에서는 필터 활성화 방법, 쿠키를 설정하는 스크립트, 쿠키가 포함되는 요청 유형(AJAX, SPA, 다른 호스트, API 클라이언트), 그리고 이 필터가 막지 못하는 대상을 설명합니다. 기본적으로 비활성화되어 있습니다.

## 활성화하기

1. `config/shieldon.php`의 `stages`에서 `Filters\CookieFilter::class`의 주석을 해제합니다(또는 패널의 [Rule components](rule-components.md) 페이지에서 스위치를 켭니다).
2. 보호할 모든 페이지가 사용하는 레이아웃의 `<head>` 안에, `@vite` 및 사용자 정의 스크립트보다 먼저 아래 컴포넌트를 배치합니다:

   ```blade
   <x-shieldon::cookie-script />
   {{-- With a Content-Security-Policy nonce: --}}
   <x-shieldon::cookie-script :nonce="Vite::cspNonce()" />
   ```

   이 컴포넌트는 쿠키를 30일간 설정하는 인라인 스크립트 하나를 출력합니다:

   ```html
   <script>document.cookie="ssjd=1; path=/; max-age=2592000; SameSite=Lax"+(location.protocol==="https:"?"; Secure":"");</script>
   ```

그러면 브라우저는 같은 호스트로 보내는 모든 요청(페이지에서 호출하는 `fetch` 및 XHR 포함)에 이 쿠키를 함께 전송하므로 요청이 통과됩니다. 쿠키가 없는 요청은 클라이언트별로 횟수가 집계됩니다. 첫 방문에는 아직 쿠키가 없으므로 `filters.cookie.window`초(1시간) 동안 `filters.cookie.limit`회(5회)까지는 통과되며, 그다음 요청에서 챌린지가 발생하고 다른 챌린지 대상 방문자와 동일하게 차단됩니다.

## AJAX와 API

중요한 것은 요청이 AJAX인지 여부가 아니라 클라이언트가 스크립트를 실행했는지 여부입니다:

| 요청 유형 | 쿠키 포함 여부 |
|---|---|
| 스크립트가 출력된 페이지에서 발생한 `fetch` / XHR / Inertia / Livewire | 예 (같은 호스트인 경우). |
| Laravel이 HTML을 렌더링하지 않는 같은 호스트의 SPA(단일 페이지 애플리케이션) | 앱이 직접 쿠키를 설정한 경우에만 포함(아래 참조). |
| 다른 호스트의 프론트엔드(`app.example.com`에서 `api.example.com` 호출) | 아니요 (쿠키는 페이지의 호스트에만 설정됨). |
| curl, 모바일 앱, 웹훅, 다른 서버, API 클라이언트 | 아니요. |

쿠키가 없는 클라이언트는 `limit`회 이후 챌린지를 받게 되며, JSON 응답을 요청하는 클라이언트는 HTTP 403 `{"message", "action": "challenge"}`를 받게 되는데 API 클라이언트는 이를 풀 수 없습니다. 따라서 이러한 클라이언트용 라우트는 `shieldon` 미들웨어 밖에 두어야 합니다. 미들웨어를 `web` 그룹에 추가하면 `routes/api.php`는 이미 제외됩니다. 스테이지는 미들웨어가 실행되는 모든 라우트에 적용되므로 특정 라우트에서만 이 필터를 끌 수는 없습니다.

## Blade로 렌더링되지 않는 프론트엔드

Blade로 렌더링되지 않는 프론트엔드는 첫 요청을 보내기 전에 `filters.cookie.name`과 `.value` 설정값으로 동일한 쿠키를 직접 설정해야 합니다:

```js
document.cookie = 'ssjd=1; path=/; max-age=2592000; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
```

## 이 필터가 막지 못하는 것

JavaScript가 직접 기록해야 하므로 쿠키에는 비밀 값이 들어갈 수 없으며 `HttpOnly` 속성도 사용할 수 없습니다. 따라서 봇이 이 쿠키를 수동으로 설정해 보내면 통과됩니다. 이 필터는 스크립트를 전혀 실행하지 않는 클라이언트만 걸러내며, 빈도(frequency) 필터는 여전히 모든 클라이언트를 집계합니다.

Laravel을 사용하지 않는 환경에서는 컴포넌트 대신 `$cookieFilter->script($nonce)`를 출력하세요.

## 함께 보기

- [동작 방식](how-it-works.md): 다른 필터들.
- [CAPTCHA 드라이버](captcha.md): 챌린지를 받은 클라이언트가 보게 되는 화면.
