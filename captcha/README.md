# Verification services

Cloudflare Turnstile, hCaptcha and Google reCAPTCHA v2 are built in. Choose one
under **Manage → Settings** and paste your two keys.

## Adding another service

Create `captcha/yourservice.php` (lowercase letters, digits, `-` or `_`):

```php
<?php
return [
    'name'    => 'Your Service',
    // Script that provides a browser object with render() and reset().
    'script'  => 'https://captcha.example/api.js?render=explicit',
    // Name of that object on window.
    'object'  => 'yourservice',
    // Name of the form field the widget fills in.
    'field'   => 'yourservice-response',
    // Server address that receives secret, response, remoteip and sitekey
    // as a form POST and answers with JSON containing "success": true.
    'verify'  => 'https://captcha.example/siteverify',
    // Hosts the browser must be allowed to load from.
    'origins' => ['https://captcha.example'],
    // Optional: where to get keys.
    'keys'    => 'https://captcha.example/dashboard',
];
```

It then appears in the list. The browser object is used as
`window.yourservice.render(element, { sitekey })`, returning a widget id, and
`window.yourservice.reset(id)`. A service that works differently needs code in
`src/Captcha.php` and `public/js/channel.js`.

Files here run as part of Channel, so only add ones you trust. Third-party
services receive your visitors' IP addresses; say so in your rules or privacy
notice. Their widgets need JavaScript.
