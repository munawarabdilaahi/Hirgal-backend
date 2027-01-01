<style>
    .hirgal-plans {
        color-scheme: light;
        --plans-background: #f6f8fb;
        --plan-surface: #fff;
        --plan-border: #dfe8f0;
        --plan-text: #17283b;
        --plan-muted: #526174;
        --plan-accent: #163b65;
        background: var(--plans-background);
        color: var(--plan-text);
    }

    .hirgal-plans .pricing-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 290px), 1fr));
        gap: 20px;
        max-width: 820px;
        margin-inline: auto;
    }

    .hirgal-plans .pricing-card {
        display: flex;
        min-width: 0;
        flex-direction: column;
        gap: 18px;
        padding: clamp(20px, 4vw, 30px);
        border: 1px solid var(--plan-border);
        border-radius: 16px;
        background: var(--plan-surface);
        text-align: left;
    }

    .hirgal-plans .pricing-card.featured { border-color: var(--plan-accent); }
    .hirgal-plans h2, .hirgal-plans h3 { color: var(--plan-text); }
    .hirgal-plans .section-intro p, .hirgal-plans .plan-meta { color: var(--plan-muted); }
    .hirgal-plans .plan-heading { margin: 0; font-size: 19px; }
    .hirgal-plans .plan-price { margin: 0; color: var(--plan-muted); font-size: 14px; }
    .hirgal-plans .plan-price strong { color: var(--plan-text); font-size: 38px; line-height: 1; letter-spacing: -.05em; }
    .hirgal-plans .plan-features { display: grid; gap: 10px; margin: 0; padding: 0; list-style: none; font-size: 14px; }
    .hirgal-plans .plan-features li { display: flex; align-items: baseline; gap: 9px; }
    .hirgal-plans .plan-features span { color: #17604c; font-weight: 700; }

    .hirgal-plans .plan-action {
        display: grid;
        place-items: center;
        min-height: 44px;
        margin-top: auto;
        padding: 8px 14px;
        border: 1px solid var(--plan-border);
        border-radius: 8px;
        background: var(--plans-background);
        color: var(--plan-text);
        font: inherit;
        font-weight: 650;
        text-decoration: none;
        cursor: pointer;
    }

    .hirgal-plans .featured .plan-action { border-color: transparent; background: var(--plan-accent); color: #fff; }
    .hirgal-plans .plan-action:hover { box-shadow: 0 4px 12px #163b6524; }
    .hirgal-plans :focus-visible { outline: 2px solid var(--plan-accent); outline-offset: 3px; }
</style>
