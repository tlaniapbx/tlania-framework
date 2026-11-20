<!DOCTYPE html>
<html lang="es-MX" data-tlania-theme="dark">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="description" content="TLANIA - Centro de control de comunicaciones" />
    <title>TLANIA - {$PAGE_NAME}</title>
    <link rel="icon" href="{$WEBPATH}themes/{$THEMENAME}/images/tania/favicon.ico">
    <link rel="apple-touch-icon" href="{$WEBPATH}themes/{$THEMENAME}/images/tania/apple-touch-icon.png">
    <script>{literal}try{var t=localStorage.getItem('tlania-theme');if(t==='light'||t==='dark'){document.documentElement.setAttribute('data-tlania-theme',t);}}catch(e){}{/literal}</script>
    <link rel="stylesheet" href="{$WEBPATH}themes/{$THEMENAME}/css/tania-fonts.css">
    <script src="{$WEBPATH}themes/{$THEMENAME}/js/tania-brand.js"></script>
    <link rel="stylesheet" href="{$WEBPATH}themes/{$THEMENAME}/css/tania-tokens.css">
    <link rel="stylesheet" href="{$WEBPATH}themes/{$THEMENAME}/css/tania-login.css">
    {$HEADER_LIBS_JQUERY}
</head>
<body class="tl-login">

<main class="tl-login__stage">
    <section class="tl-login__hero" aria-hidden="true">
        <div class="tl-orbit tl-orbit--outer"></div>
        <div class="tl-orbit tl-orbit--inner"><span class="tl-orbit__node"></span></div>
        <div class="tl-login__halo"></div>
        <img class="tl-login__emblem" src="{$WEBPATH}themes/{$THEMENAME}/images/tania/tania-hero.webp" width="699" height="760" alt="" fetchpriority="high">
        <p class="tl-login__tagline">Conexiones <span>con identidad.</span></p>
    </section>

    <section class="tl-login__panel">
        <div class="tl-card-glass">
            <div class="tl-greca-line" aria-hidden="true"></div>
            <header class="tl-login__head">
                <img class="tl-login__mark" src="{$WEBPATH}themes/{$THEMENAME}/images/tania/tania-mark.webp" width="56" height="56" alt="TLANIA">
                <div>
                    <p class="tl-kicker">Mesofuturismo digital</p>
                    <h1 class="tl-login__title">Centro de control</h1>
                </div>
            </header>
            <p class="tl-login__lead">Ingresa para administrar tu central telefónica.</p>

{if !empty($LOGIN_INCORRECT)}
            <div class="tl-alert tl-alert--danger" role="alert">
                <span class="tl-alert__icon" aria-hidden="true">!</span>
                <span>{$LOGIN_INCORRECT}</span>
            </div>
{/if}

            <form method="post" class="tl-form" autocomplete="off">
                <div class="tl-field">
                    <label class="tl-label" for="input_user">{$USERNAME}</label>
                    <input type="text" class="tl-input" name="input_user" id="input_user" autocomplete="username" autofocus required />
                </div>
                <div class="tl-field">
                    <label class="tl-label" for="input_pass">{$PASSWORD}</label>
                    <div class="tl-input-wrap">
                        <input type="password" class="tl-input" name="input_pass" id="input_pass" autocomplete="current-password" required />
                        <button type="button" class="tl-reveal" aria-label="Mostrar u ocultar contraseña" aria-pressed="false">
                            <svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z" fill="none" stroke="currentColor" stroke-width="1.8"/><circle cx="12" cy="12" r="3" fill="none" stroke="currentColor" stroke-width="1.8"/></svg>
                        </button>
                    </div>
                </div>
                <button type="submit" class="tl-btn tl-btn--accent tl-btn--block" name="submit_login">
                    <span>{$SUBMIT}</span>
                    <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M5 12h13M13 6l6 6-6 6" fill="none" stroke="currentColor" stroke-width="2"/></svg>
                </button>
            </form>

            <footer class="tl-login__foot">
                <span data-tl-keep>TLANIA · basado en <a href="http://www.issabel.org" target="_blank" rel="noopener">Issabel</a> {$ISSABEL_LICENSED} <a href="http://www.opensource.org/licenses/gpl-license.php" target="_blank" rel="noopener">GPL</a> · 2006 - {$currentyear}</span>
                <button type="button" class="tl-theme-toggle" aria-label="Cambiar tema claro u oscuro">
                    <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><circle cx="12" cy="12" r="4.5" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="M12 2v2.5M12 19.5V22M2 12h2.5M19.5 12H22M4.9 4.9l1.8 1.8M17.3 17.3l1.8 1.8M4.9 19.1l1.8-1.8M17.3 6.7l1.8-1.8" stroke="currentColor" stroke-width="1.8"/></svg>
                </button>
            </footer>
        </div>
    </section>
</main>

<script src="{$WEBPATH}themes/{$THEMENAME}/js/tania.js"></script>
</body>
</html>
