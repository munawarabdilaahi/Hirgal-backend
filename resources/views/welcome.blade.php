<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Bring projects, tasks, and team conversations together with Hirgal.">
    <meta name="theme-color" content="#f6f8fb">
    <title>Hirgal — Work and projects, in sync</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}" sizes="any">
    @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
        <link rel="icon" type="image/png" sizes="32x32" href="{{ Vite::asset('frontend/src/assets/brand/hirgal-favicon-32.png') }}">
    @endif
    <style>
        :root { color-scheme: light; font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; color: #17283b; background: #f6f8fb; font-synthesis: none; text-rendering: optimizeLegibility; -webkit-font-smoothing: antialiased; }
        * { box-sizing: border-box; }
        body { margin: 0; min-width: 320px; }
        a { color: inherit; text-decoration: none; }
        .page { overflow: hidden; }
        .wrap { width: min(1160px, calc(100% - 48px)); margin: 0 auto; }
        .nav { height: 82px; display: flex; align-items: center; justify-content: space-between; }
        .brand { display: inline-flex; align-items: center; }
        .brand img { display: block; width: 164px; height: auto; }
        .nav-links { display: flex; align-items: center; gap: 34px; color: #526174; font-size: 14px; font-weight: 550; }
        .nav-links a:hover, .footer a:hover { color: #1d63d8; }
        .nav-links .button { color: white; }
        .mobile-menu { display: none; position: relative; color: #526174; font-size: 13px; }
        .mobile-menu summary { list-style: none; cursor: pointer; padding: 10px 12px; border: 1px solid #dce4ed; border-radius: 9px; background: white; font-weight: 650; }
        .mobile-menu summary::-webkit-details-marker { display: none; }
        .mobile-menu-panel { position: absolute; z-index: 5; top: calc(100% + 8px); right: 0; display: grid; width: 190px; gap: 2px; padding: 7px; border: 1px solid #e0e7ee; border-radius: 11px; background: white; box-shadow: 0 12px 28px #1c38541c; }
        .mobile-menu-panel a { padding: 9px 10px; border-radius: 7px; }
        .mobile-menu-panel a:hover { color: #163b65; background: #f1f5fa; }
        .button { min-height: 44px; display: inline-flex; align-items: center; justify-content: center; gap: 9px; padding: 0 19px; border: 1px solid transparent; border-radius: 10px; font-size: 14px; font-weight: 650; transition: transform .18s ease, box-shadow .18s ease, background .18s ease; }
        .button:hover { transform: translateY(-1px); }
        .button-primary { color: white; background: #163b65; box-shadow: 0 8px 18px #163b6524; }
        .button-primary:hover { background: #1d4e80; box-shadow: 0 10px 24px #163b6530; }
        .button-light { color: #163b65; background: white; border-color: #dce4ed; }
        .hero { position: relative; padding: 58px 0 72px; }
        .hero::before { position: absolute; z-index: -1; top: -16px; left: 50%; width: 1080px; height: 610px; content: ""; transform: translateX(-50%); background: radial-gradient(ellipse at 53% 44%, #e8f0fc 0%, #f6f8fb 63%, transparent 76%); }
        .hero-grid { display: grid; grid-template-columns: .92fr 1.08fr; align-items: center; gap: 52px; }
        .eyebrow { display: inline-flex; align-items: center; gap: 9px; color: #17604c; font-size: 12px; font-weight: 750; letter-spacing: .11em; text-transform: uppercase; }
        .eyebrow::before { width: 8px; height: 8px; border-radius: 50%; content: ""; background: #16a36a; box-shadow: 0 0 0 4px #16a36a1c; }
        h1 { max-width: 540px; margin: 19px 0 18px; color: #142b43; font-size: clamp(42px, 5.2vw, 64px); line-height: 1.04; letter-spacing: -.055em; }
        .hero-copy { max-width: 495px; margin: 0; color: #5b6b7d; font-size: 17px; line-height: 1.75; }
        .hero-actions { display: flex; flex-wrap: wrap; gap: 12px; margin-top: 30px; }
        .hero-note { display: flex; align-items: center; gap: 9px; margin-top: 23px; color: #748194; font-size: 12px; }
        .check { display: inline-grid; width: 18px; height: 18px; place-items: center; border-radius: 50%; color: #147451; background: #dff5eb; font-size: 12px; font-weight: 800; }
        .preview { position: relative; padding: 17px; border: 1px solid #dce5ef; border-radius: 20px; background: #fff; box-shadow: 0 28px 70px #24466b17, 0 4px 12px #24466b0b; transform: perspective(1200px) rotateY(-3deg) rotateX(1deg); }
        .preview-top { display: flex; align-items: center; justify-content: space-between; padding: 3px 3px 16px; }
        .preview-brand { display: flex; align-items: center; gap: 9px; color: #1e3550; font-size: 13px; font-weight: 750; }
        .mark { display: grid; width: 26px; height: 26px; place-items: center; border-radius: 8px; color: white; background: #163b65; font-size: 13px; font-weight: 800; }
        .preview-user { display: flex; align-items: center; gap: 8px; color: #667487; font-size: 11px; }
        .avatar { display: grid; width: 26px; height: 26px; place-items: center; border-radius: 50%; color: #164b3b; background: #d8f0e7; font-size: 10px; font-weight: 750; }
        .preview-body { display: grid; grid-template-columns: 125px 1fr; min-height: 300px; overflow: hidden; border: 1px solid #e6ebf1; border-radius: 13px; }
        .preview-side { padding: 19px 10px; background: #f8fafc; border-right: 1px solid #e9edf2; }
        .side-label { margin: 0 0 13px 8px; color: #99a4b1; font-size: 9px; font-weight: 750; letter-spacing: .1em; }
        .side-item { margin: 5px 0; padding: 8px; border-radius: 7px; color: #637286; font-size: 10px; }
        .side-item.active { color: #17416c; background: #e8f0fb; font-weight: 700; }
        .preview-content { padding: 22px 19px; }
        .content-heading { display: flex; justify-content: space-between; align-items: center; margin-bottom: 17px; }
        .content-heading strong { color: #223951; font-size: 14px; }
        .tiny-button { padding: 7px 9px; border-radius: 6px; color: white; background: #163b65; font-size: 9px; font-weight: 650; }
        .stat-row { display: grid; grid-template-columns: repeat(3, 1fr); gap: 9px; margin-bottom: 16px; }
        .stat { padding: 10px; border: 1px solid #e9edf2; border-radius: 8px; }
        .stat span { display: block; color: #8a97a6; font-size: 8px; }
        .stat b { display: block; margin-top: 5px; color: #243c56; font-size: 15px; }
        .project-card { padding: 12px; border: 1px solid #e8edf3; border-radius: 9px; }
        .project-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px; color: #2a4058; font-size: 10px; font-weight: 700; }
        .project-head small { color: #8793a2; font-size: 8px; font-weight: 500; }
        .task { display: grid; grid-template-columns: 13px 1fr auto; align-items: center; gap: 7px; padding: 8px 0; border-top: 1px solid #f0f2f5; color: #536477; font-size: 9px; }
        .task-check { width: 11px; height: 11px; border: 1px solid #b8c4d1; border-radius: 3px; }
        .task-check.done { border-color: #16a36a; background: #16a36a; box-shadow: inset 0 0 0 2px white; }
        .pill { padding: 4px 6px; border-radius: 10px; color: #176a50; background: #e5f6ef; font-size: 8px; }
        .pill.blue { color: #315e9b; background: #e9f1fc; }
        .float-note { position: absolute; right: -20px; bottom: 25px; display: flex; align-items: center; gap: 10px; padding: 11px 14px; border: 1px solid #e5ebf0; border-radius: 12px; background: white; box-shadow: 0 12px 30px #203b581b; }
        .float-icon { display: grid; width: 28px; height: 28px; place-items: center; border-radius: 9px; color: #17664b; background: #e3f5ec; font-size: 14px; }
        .float-note strong, .float-note small { display: block; }
        .float-note strong { color: #24384e; font-size: 10px; }
        .float-note small { margin-top: 3px; color: #7f8b99; font-size: 9px; }
        .demo-kicker { display: flex; align-items: center; gap: 7px; color: #728194; font-size: 9px; font-weight: 750; letter-spacing: .08em; text-transform: uppercase; }
        .demo-live { width: 7px; height: 7px; border-radius: 50%; background: #16a36a; box-shadow: 0 0 0 3px #16a36a1c; }
        .demo-frame { overflow: hidden; border: 1px solid #e6ebf1; border-radius: 13px; background: #fff; }
        .demo-scene { display: none; min-height: 274px; grid-template-columns: 125px 1fr; }
        .demo-scene.is-active { display: grid; animation: demo-in .32s ease both; }
        @keyframes demo-in { from { opacity: .45; transform: translateY(4px); } to { opacity: 1; transform: translateY(0); } }
        .demo-caption { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 11px 13px; border-top: 1px solid #edf0f4; }
        .demo-caption strong { display: block; color: #27405b; font-size: 10px; }
        .demo-caption small { display: block; margin-top: 3px; color: #8491a0; font-size: 9px; }
        .demo-play { display: inline-flex; align-items: center; gap: 6px; padding: 7px 10px; border: 1px solid #dce5ed; border-radius: 7px; color: #3f536a; background: #fff; font-size: 9px; font-weight: 650; cursor: pointer; }
        .demo-play:hover { color: #163b65; background: #f6f9fc; }
        .demo-steps { display: flex; gap: 5px; padding: 0 13px 12px; }
        .demo-step { position: relative; flex: 1; height: 4px; overflow: hidden; padding: 0; border: 0; border-radius: 4px; background: #e7edf2; cursor: pointer; }
        .demo-step::after { position: absolute; inset: 0; content: ""; transform: scaleX(0); transform-origin: left; background: #16a36a; }
        .demo-step.is-active::after { animation: demo-progress 4.8s linear forwards; }
        .demo-steps.is-paused .demo-step.is-active::after { animation-play-state: paused; }
        @keyframes demo-progress { to { transform: scaleX(1); } }
        .scene-main { min-width: 0; padding: 19px 17px; }
        .scene-title { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 13px; color: #263c53; font-size: 12px; font-weight: 750; }
        .scene-meta { display: flex; align-items: center; gap: 6px; color: #8190a0; font-size: 8px; font-weight: 500; }
        .scene-card { padding: 11px; border: 1px solid #e8edf3; border-radius: 8px; background: #fff; }
        .scene-card + .scene-card { margin-top: 8px; }
        .scene-label { display: block; margin-bottom: 6px; color: #8592a1; font-size: 8px; }
        .scene-value { color: #324960; font-size: 9px; font-weight: 650; }
        .scene-row { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
        .mini-avatars { display: flex; padding-left: 2px; }
        .mini-avatars span { display: grid; width: 22px; height: 22px; place-items: center; margin-left: -3px; border: 2px solid white; border-radius: 50%; color: #275b4b; background: #dff1e9; font-size: 7px; font-weight: 750; }
        .mini-avatars span:nth-child(2) { color: #425b88; background: #e3eaf7; }
        .mini-avatars span:nth-child(3) { color: #865a38; background: #f6eadd; }
        .progress-track { height: 5px; margin-top: 9px; overflow: hidden; border-radius: 5px; background: #edf1f5; }
        .progress-track span { display: block; width: 62%; height: 100%; border-radius: inherit; background: #16a36a; }
        .comment { display: flex; align-items: flex-start; gap: 8px; padding: 8px 0; border-top: 1px solid #f0f2f5; }
        .comment:first-of-type { border-top: 0; }
        .comment p { margin: 0; color: #55677a; font-size: 8px; line-height: 1.5; }
        .comment b { display: block; margin-bottom: 2px; color: #334a61; font-size: 8px; }
        .comment-compose { margin-top: 5px; padding: 8px 9px; border: 1px solid #e7ecf1; border-radius: 6px; color: #99a4b0; font-size: 8px; }
        .scene-side .side-item { white-space: nowrap; }
        .features { padding: 55px 0 68px; background: white; border-top: 1px solid #e9eef4; border-bottom: 1px solid #e9eef4; }
        .section-intro { max-width: 600px; margin: 0 auto 35px; text-align: center; }
        .section-intro h2 { margin: 0 0 10px; color: #18334f; font-size: 30px; letter-spacing: -.035em; }
        .section-intro p { margin: 0; color: #6b7989; font-size: 14px; line-height: 1.7; }
        .feature-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; }
        .feature { padding: 21px; border: 1px solid #e6ebf1; border-radius: 13px; background: #fff; }
        .feature-icon { display: grid; width: 37px; height: 37px; place-items: center; border-radius: 11px; color: #1a527e; background: #eaf2fb; font-size: 17px; }
        .feature h3 { margin: 15px 0 7px; color: #203950; font-size: 15px; }
        .feature p { margin: 0; color: #6c7a8a; font-size: 12px; line-height: 1.7; }
        .content-section { padding: 74px 0; scroll-margin-top: 22px; }
        .content-section.soft { background: #f2f6fa; border-top: 1px solid #e7edf3; border-bottom: 1px solid #e7edf3; }
        .content-grid { display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; }
        .content-card { padding: 23px; border: 1px solid #e2e9f0; border-radius: 14px; background: white; }
        .content-card h3 { margin: 16px 0 8px; color: #203950; font-size: 15px; }
        .content-card p { margin: 0; color: #6c7a8a; font-size: 12px; line-height: 1.75; }
        .content-card .feature-icon { width: 40px; height: 40px; }
        .security-layout { display: grid; grid-template-columns: .9fr 1.1fr; align-items: center; gap: 50px; }
        .security-copy h2 { margin: 13px 0 10px; color: #18334f; font-size: 30px; letter-spacing: -.035em; }
        .security-copy p { margin: 0; color: #6b7989; font-size: 14px; line-height: 1.75; }
        .security-list { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
        .security-item { display: flex; align-items: center; gap: 10px; padding: 14px; border: 1px solid #e2e9f0; border-radius: 11px; background: white; color: #3d536a; font-size: 12px; font-weight: 600; }
        .security-item .check { flex: 0 0 18px; }
        .faq-list { max-width: 800px; margin: 0 auto; }
        .faq-list details { padding: 18px 20px; border: 1px solid #e2e9f0; border-radius: 11px; background: white; }
        .faq-list details + details { margin-top: 9px; }
        .faq-list summary { position: relative; padding-right: 25px; color: #263e56; font-size: 13px; font-weight: 700; cursor: pointer; list-style: none; }
        .faq-list summary::-webkit-details-marker { display: none; }
        .faq-list summary::after { position: absolute; right: 0; content: "+"; color: #1b7356; font-size: 18px; font-weight: 500; }
        .faq-list details[open] summary::after { content: "−"; }
        .faq-list details p { margin: 12px 0 0; color: #6c7a8a; font-size: 12px; line-height: 1.75; }
        .closing { display: flex; align-items: center; justify-content: space-between; gap: 25px; margin: 48px auto; padding: 31px 36px; border-radius: 17px; color: white; background: linear-gradient(110deg, #163b65, #214f7c); }
        .closing h2 { margin: 0 0 6px; font-size: 22px; letter-spacing: -.025em; }
        .closing p { margin: 0; color: #d3e0ed; font-size: 13px; }
        .closing .button { color: #163b65; background: white; white-space: nowrap; }
        .footer { display: flex; align-items: center; justify-content: space-between; padding: 23px 0 28px; border-top: 1px solid #e7ecf2; color: #7c8998; font-size: 11px; }
        .footer img { width: 112px; }
        .footer-links { display: flex; gap: 18px; }
        @media (max-width: 850px) { .hero-grid { grid-template-columns: 1fr; gap: 38px; } .hero-copy { max-width: 600px; } .preview { max-width: 650px; margin: 0 auto; transform: none; } .hero { padding-top: 39px; } }
        @media (max-width: 900px) { .nav-links { gap: 15px; font-size: 12px; } .security-layout { grid-template-columns: 1fr; gap: 25px; } }
        @media (max-width: 600px) { .wrap { width: min(100% - 32px, 1160px); } .nav { height: 70px; } .brand img { width: 137px; } .nav-links { gap: 8px; } .nav-links > a:not(.button) { display: none; } .mobile-menu { display: block; } .nav-links .button { min-height: 39px; padding: 0 13px; } .hero { padding: 35px 0 48px; } h1 { font-size: 43px; } .hero-copy { font-size: 15px; } .hero-actions { margin-top: 23px; } .hero-actions .button { flex: 1; } .preview { padding: 10px; border-radius: 15px; } .preview-body, .demo-scene { grid-template-columns: 93px 1fr; min-height: 245px; } .preview-side { padding: 15px 6px; } .preview-content, .scene-main { padding: 16px 10px; } .float-note { right: -5px; bottom: 12px; } .demo-caption { align-items: flex-start; } .feature-grid, .content-grid { grid-template-columns: 1fr; } .features { padding: 43px 0 48px; } .content-section { padding: 48px 0; } .section-intro h2, .security-copy h2 { font-size: 25px; } .security-list { grid-template-columns: 1fr; } .pricing-card { padding: 24px 18px; } .closing { align-items: flex-start; flex-direction: column; margin: 34px auto; padding: 25px; } .footer { align-items: flex-start; flex-direction: column; gap: 13px; } }
        @media (prefers-reduced-motion: reduce) { *, *::before, *::after { scroll-behavior: auto !important; transition-duration: .01ms !important; } }
        :root { --motion-ease: cubic-bezier(.22, 1, .36, 1); --motion-duration: 520ms; }
        .demo-frame { background: radial-gradient(ellipse at top right, #e9f5f2, #f8fbff 65%); }
        .demo-scene.is-active { animation: none; }
        .demo-step { height: 32px; border-radius: 7px; background: #edf3fa; color: #35516d; font-family: inherit; font-size: 11px; font-weight: 650; }
        .demo-step::after { top: auto; height: 3px; }
        .demo-step.is-active { background: #dfeaf7; color: #163b65; }
        .demo-steps.is-paused .demo-step.is-active::after { animation: none; transform: scaleX(1); }
        .section-intro h2, .security-copy h2 { line-height: 1.2; }
        .content-card h3 { margin-block: 15px 7px; }
        .feature, .content-card { transition: transform 240ms var(--motion-ease), border-color 240ms var(--motion-ease); }
        @media (hover: hover) {
            .feature:hover, .content-card:hover { transform: translateY(-3px); border-color: #afc5dd; }
        }
        :focus-visible { outline: 2px solid #2563eb; outline-offset: 3px; }
        @keyframes hirgal-rise { from { opacity: 0; translate: 0 14px; } to { opacity: 1; translate: 0 0; } }
        @keyframes hirgal-fill { from { transform: scaleX(0); } to { transform: scaleX(1); } }
        @media (prefers-reduced-motion: no-preference) {
            html { scroll-behavior: smooth; }
            .motion-enter { animation: hirgal-rise var(--motion-duration) var(--motion-ease) both; }
            .demo-frame.is-playing .is-active .scene-title,
            .demo-frame.is-playing .is-active .scene-card,
            .demo-frame.is-playing .is-active .comment { animation: hirgal-rise var(--motion-duration) var(--motion-ease) both; }
            .demo-frame.is-playing .is-active .scene-card { animation-delay: 180ms; }
            .demo-frame.is-playing .is-active .scene-card + .scene-card { animation-delay: 1100ms; }
            .demo-frame.is-playing .is-active .comment + .comment { animation-delay: 1900ms; }
            .demo-frame.is-playing .is-active .progress-track span { transform-origin: left; animation: hirgal-fill 950ms 550ms var(--motion-ease) both; }
        }
        @media (prefers-reduced-motion: reduce) {
            .demo-step.is-active::after { animation: none; transform: scaleX(1); }
            .button:hover, .feature:hover, .content-card:hover { transform: none; }
        }
        .footer-links { flex-wrap: wrap; }
    </style>
    @include('settings.plan-styles')
    @if (file_exists(public_path('build/fonts-manifest.json')) || file_exists(public_path('hot')))
        @fonts
    @endif
    <style>
        body, .nav-links, .mobile-menu, .footer-links, .hero-copy, .faq-list summary,
        .feature p, .content-card p, .security-item, .faq-list details p,
        .hirgal-plans .plan-action { font-size: 14px; }
        h1 { font-size: 24px; }
        .section-intro h2, .security-copy h2, .closing h2, .feature h3, .content-card h3,
        .hirgal-plans .plan-heading { font-size: 18px; }
        .section-intro p, .security-copy p, .closing p, .footer, .hirgal-plans .plan-price { font-size: 12px; }
    </style>
</head>
<body>
<div class="page">
    <header class="wrap nav">
        <a class="brand" href="/" aria-label="Hirgal home">
            @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
                <img src="{{ Vite::asset('frontend/src/assets/brand/hirgal-logo-full.png') }}" alt="Hirgal — Work and Project Management">
            @else
                <strong style="color:#163b65;font-size:22px;letter-spacing:.08em">HIRGAL</strong>
            @endif
        </a>
        <nav class="nav-links" aria-label="Main navigation">
            <a href="#system-preview">Preview</a>
            <a href="#features">Features</a>
            <a href="#solutions">Solutions</a>
            <a href="#pricing">Pricing</a>
            <a href="#security">Security</a>
            <a href="#faq">FAQ</a>
            <details class="mobile-menu">
                <summary>Menu</summary>
                <div class="mobile-menu-panel">
                    <a href="#system-preview">Preview</a><a href="#features">Features</a><a href="#solutions">Solutions</a><a href="#pricing">Pricing</a><a href="#security">Security</a><a href="#faq">FAQ</a>
                </div>
            </details>
            <a class="button button-primary" href="{{ route('login') }}">Login <span aria-hidden="true">→</span></a>
        </nav>
    </header>

    <main>
        <section class="hero" id="system-preview">
            <div class="wrap hero-grid">
                <div>
                    <span class="eyebrow">A clearer way to work together</span>
                    <h1>Make good work move forward.</h1>
                    <p class="hero-copy">Keep your projects, tasks, and team conversations in one calm, clear workspace. Know what needs doing and where every task stands.</p>
                    <div class="hero-actions">
                        <a class="button button-primary" href="{{ route('login') }}">Open your workspace <span aria-hidden="true">→</span></a>
                        <a class="button button-light" href="#features">Explore Hirgal</a>
                    </div>
                    <p class="hero-note"><span class="check" aria-hidden="true">✓</span> Projects, assignments, and discussion together</p>
                </div>
                <div class="preview" aria-label="Interactive Hirgal product walkthrough">
                    <div class="preview-top">
                        <div class="preview-brand"><span class="mark">H</span> HIRGAL</div>
                        <div class="demo-kicker"><span class="demo-live" aria-hidden="true"></span> Product walkthrough</div>
                    </div>
                    <div class="demo-frame" data-hirgal-demo>
                        <div class="demo-scene is-active" data-demo-scene="0">
                            <aside class="preview-side scene-side" aria-hidden="true"><p class="side-label">WORKSPACE</p><div class="side-item">⌂ &nbsp; Dashboard</div><div class="side-item active">▣ &nbsp; Projects</div><div class="side-item">☑ &nbsp; My work</div><div class="side-item">♧ &nbsp; Teams</div></aside>
                            <div class="scene-main"><div class="scene-title"><span>Projects</span><span class="tiny-button">+ New project</span></div><div class="scene-card"><span class="scene-label">PROJECT</span><div class="scene-row"><span class="scene-value">Website refresh</span><span class="pill blue">In progress</span></div><div class="progress-track"><span></span></div><div class="scene-row" style="margin-top:9px"><span class="scene-meta">Progress</span><span class="scene-meta">62%</span></div></div><div class="scene-card"><div class="scene-row"><span class="scene-value">Project team</span><span class="mini-avatars"><span>AM</span><span>JK</span><span>+</span></span></div></div></div>
                        </div>
                        <div class="demo-scene" data-demo-scene="1" aria-hidden="true">
                            <aside class="preview-side scene-side" aria-hidden="true"><p class="side-label">WORKSPACE</p><div class="side-item">⌂ &nbsp; Dashboard</div><div class="side-item">▣ &nbsp; Projects</div><div class="side-item active">☑ &nbsp; My work</div><div class="side-item">♧ &nbsp; Teams</div></aside>
                            <div class="scene-main"><div class="scene-title"><span>Task details</span><span class="pill blue">In progress</span></div><div class="scene-card"><span class="scene-label">WEBSITE REFRESH</span><div class="scene-value">Prepare launch content</div><div class="scene-row" style="margin-top:11px"><span class="scene-meta">Assigned to</span><span class="mini-avatars"><span>AM</span><span>JK</span></span></div></div><div class="scene-card"><div class="scene-row"><span><span class="scene-label">DUE DATE</span><span class="scene-value">Friday, 18 July</span></span><span class="pill">Priority · Normal</span></div></div></div>
                        </div>
                        <div class="demo-scene" data-demo-scene="2" aria-hidden="true">
                            <aside class="preview-side scene-side" aria-hidden="true"><p class="side-label">PROJECT</p><div class="side-item">Overview</div><div class="side-item active">☷ &nbsp; Tasks</div><div class="side-item">Files</div><div class="side-item">Activity</div></aside>
                            <div class="scene-main"><div class="scene-title"><span>Task discussion</span><span class="scene-meta">2 people</span></div><div class="scene-card"><div class="comment"><span class="avatar">AM</span><p><b>Amina · Task creator</b>How is the launch content coming along?</p></div><div class="comment"><span class="avatar" style="color:#425b88;background:#e3eaf7">JK</span><p><b>Jamal · Assignee</b>Draft is ready. I’ll share it for review this afternoon.</p></div><div class="comment-compose">Write a reply…</div></div></div>
                        </div>
                        <div class="demo-caption"><span><strong data-demo-title>Bring projects into one clear view</strong><small data-demo-description>See the project, its progress, and the people working on it.</small></span><button class="demo-play" type="button" data-demo-toggle aria-label="Pause product walkthrough">Ⅱ &nbsp; Pause</button></div>
                        <div class="demo-steps" data-demo-steps role="group" aria-label="Choose a walkthrough step"><button type="button" class="demo-step is-active" data-demo-step="0" aria-label="Show Projects walkthrough" aria-pressed="true"></button><button type="button" class="demo-step" data-demo-step="1" aria-label="Show Tasks walkthrough" aria-pressed="false"></button><button type="button" class="demo-step" data-demo-step="2" aria-label="Show Discussion walkthrough" aria-pressed="false"></button></div>
                    </div>
                </div>
            </div>
        </section>

        <section class="features" id="features">
            <div class="wrap">
                <div class="section-intro">
                    <h2>Everything your team needs to stay aligned</h2>
                    <p>Give the work a clear home, make ownership visible, and keep conversations close to the tasks they move forward.</p>
                </div>
                <div class="feature-grid">
                    <article class="feature"><span class="feature-icon" aria-hidden="true">▦</span><h3>Projects with a clear view</h3><p>Bring project details and progress into one shared place your team can return to.</p></article>
                    <article class="feature"><span class="feature-icon" aria-hidden="true">☑</span><h3>Tasks with clear owners</h3><p>Assign work, follow progress, and keep the next step easy to understand.</p></article>
                    <article class="feature"><span class="feature-icon" aria-hidden="true">◌</span><h3>Discussion in context</h3><p>Ask for updates and reply where the task lives, so the conversation stays connected.</p></article>
                </div>
                <div class="closing">
                    <div><h2>Ready to get back to your work?</h2><p>Sign in to open your Hirgal workspace.</p></div>
                    <a class="button" href="{{ route('login') }}">Login to Hirgal <span aria-hidden="true">→</span></a>
                </div>
            </div>
        </section>

        <section class="content-section soft" id="solutions">
            <div class="wrap">
                <div class="section-intro"><span class="eyebrow">Solutions</span><h2>One workspace for the way your team works</h2><p>Use Hirgal to coordinate shared projects, assign day-to-day work, and keep everyone aligned as plans move forward.</p></div>
                <div class="content-grid">
                    <article class="content-card"><span class="feature-icon" aria-hidden="true">▦</span><h3>Project teams</h3><p>Keep project context, milestones, assigned work, and updates together so the team can see what is moving and what needs attention.</p></article>
                    <article class="content-card"><span class="feature-icon" aria-hidden="true">☑</span><h3>Team leads</h3><p>Assign tasks to the right members, follow progress, and ask for a status update without losing the discussion in another place.</p></article>
                    <article class="content-card"><span class="feature-icon" aria-hidden="true">◌</span><h3>Individual contributors</h3><p>See your work, understand who is involved, and reply directly in a task discussion when you have an update.</p></article>
                </div>
            </div>
        </section>

        <section class="content-section hirgal-plans" id="pricing">
            <div class="wrap">
                <div class="section-intro">
                    <h2>Pricing per workspace</h2>
                    <p>Member limits include active members and administrators.</p>
                </div>
                <div class="pricing-grid">
                    @foreach ($plans as $plan)
                        <article @class(['pricing-card', 'featured' => $plan->slug === 'business'])>
                            <h3 class="plan-heading">{{ $plan->name }}</h3>
                            <p class="plan-price"><strong>${{ number_format($plan->monthly_price_cents / 100, $plan->monthly_price_cents % 100 === 0 ? 0 : 2) }}</strong> USD / month</p>
                            <ul class="plan-features">
                                <li><span aria-hidden="true">✓</span> Up to {{ $plan->member_limit }} active members</li>
                                <li><span aria-hidden="true">✓</span> Projects and task assignments</li>
                                <li><span aria-hidden="true">✓</span> Task discussions and replies</li>
                                <li><span aria-hidden="true">✓</span> Work notifications</li>
                                @if ($plan->trial_days > 0)
                                    <li><span aria-hidden="true">✓</span> {{ $plan->trial_days }}-day trial for eligible new workspaces</li>
                                @endif
                            </ul>
                            <a class="plan-action" href="{{ route('login') }}">Sign in to Hirgal</a>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="content-section soft" id="security">
            <div class="wrap security-layout">
                <div class="security-copy"><span class="eyebrow">Security and access</span><h2>Keep work visible to the right people</h2><p>Hirgal uses account roles and permissions to control access to workspace areas. Project and task discussions stay available to people who can access that work.</p></div>
                <div class="security-list"><div class="security-item"><span class="check" aria-hidden="true">✓</span>Role and permission checks</div><div class="security-item"><span class="check" aria-hidden="true">✓</span>Task-level discussion access</div><div class="security-item"><span class="check" aria-hidden="true">✓</span>Workspace sign-in controls</div><div class="security-item"><span class="check" aria-hidden="true">✓</span>Activity history in the app</div></div>
            </div>
        </section>

        <section class="content-section" id="faq">
            <div class="wrap">
                <div class="section-intro"><span class="eyebrow">FAQ</span><h2>Questions about getting started</h2><p>A few quick answers about joining and using a Hirgal workspace.</p></div>
                <div class="faq-list">
                    <details><summary>How do I open my Hirgal workspace?</summary><p>Choose Login and sign in with the account invited to your workspace. After successful sign-in, Hirgal takes you to your dashboard.</p></details>
                    <details><summary>How do I join a team?</summary><p>Ask your workspace administrator to invite your email address. Open the invitation email and follow its accept link.</p></details>
                    <details><summary>What can I manage in Hirgal?</summary><p>Depending on your account permissions, you can work with projects, tasks, team assignments, and task discussions.</p></details>
                    <details><summary>Who can read a task discussion?</summary><p>People who have access to the task can view its discussion. The same access rules apply when a reply is added.</p></details>
                </div>
            </div>
        </section>
    </main>

    <footer class="wrap footer">
        <span>© {{ date('Y') }} Hirgal. Work and projects, in sync.</span>
        <div class="footer-links"><a href="#system-preview">Preview</a><a href="#features">Features</a><a href="#solutions">Solutions</a><a href="#pricing">Pricing</a><a href="#security">Security</a><a href="#faq">FAQ</a><a href="{{ route('login') }}">Login</a></div>
    </footer>
</div>
<script>
    document.querySelectorAll('.mobile-menu a').forEach((link) => {
        link.addEventListener('click', () => { link.closest('details').open = false; });
    });

    if ('IntersectionObserver' in window && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        const reveal = new IntersectionObserver((entries, observer) => {
            entries.forEach((entry) => {
                if (!entry.isIntersecting) return;
                entry.target.classList.add('motion-enter');
                observer.unobserve(entry.target);
            });
        }, { threshold: 0.12 });

        document.querySelectorAll('.hero-grid > div:first-child, .preview, .section-intro, .feature-grid, .content-grid, .pricing-card, .security-layout, .faq-list, .closing, .footer')
            .forEach((element) => reveal.observe(element));
    }

    (() => {
        const demo = document.querySelector('[data-hirgal-demo]');
        if (!demo) return;

        const scenes = [...demo.querySelectorAll('[data-demo-scene]')];
        const steps = [...demo.querySelectorAll('[data-demo-step]')];
        const stepLabels = ['Projects', 'Tasks', 'Discussion'];
        steps.forEach((step, index) => { step.textContent = stepLabels[index]; });
        const title = demo.querySelector('[data-demo-title]');
        const description = demo.querySelector('[data-demo-description]');
        const toggle = demo.querySelector('[data-demo-toggle]');
        const progress = demo.querySelector('[data-demo-steps]');
        const captions = [
            ['Bring projects into one clear view', 'See the project, its progress, and the people working on it.'],
            ['Give every task a clear owner', 'Keep the assignment, status, and due date easy to find.'],
            ['Keep discussion with the task', 'Ask for an update and reply in the same place as the work.'],
        ];
        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        let current = 0;
        let playing = !reducedMotion;
        let timer;

        const render = (index) => {
            current = (index + scenes.length) % scenes.length;
            scenes.forEach((scene, sceneIndex) => {
                const active = sceneIndex === current;
                scene.classList.toggle('is-active', active);
                scene.setAttribute('aria-hidden', String(!active));
            });
            steps.forEach((step, stepIndex) => {
                const active = stepIndex === current;
                step.classList.toggle('is-active', active);
                step.setAttribute('aria-pressed', String(active));
            });
            title.textContent = captions[current][0];
            description.textContent = captions[current][1];
        };

        const setPlaying = (nextPlaying) => {
            playing = nextPlaying;
            demo.classList.toggle('is-playing', playing);
            progress.classList.toggle('is-paused', !playing);
            toggle.innerHTML = playing ? 'Ⅱ &nbsp; Pause' : '▶ &nbsp; Play';
            toggle.setAttribute('aria-label', `${playing ? 'Pause' : 'Play'} product walkthrough`);
            window.clearInterval(timer);
            if (playing) timer = window.setInterval(() => render(current + 1), 4800);
        };

        steps.forEach((step) => step.addEventListener('click', () => {
            setPlaying(false);
            render(Number(step.dataset.demoStep));
        }));
        toggle.addEventListener('click', () => setPlaying(!playing));
        render(0);
        setPlaying(playing);
    })();
</script>
</body>
</html>
