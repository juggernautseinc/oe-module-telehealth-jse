<?php

/**
 * Stripe Checkout success return page.
 *
 * Standalone HTML only — do not bootstrap OpenEMR here. Stripe returns the
 * browser to this URL in a new window that often has no OpenEMR session cookie
 * (SameSite / new-tab context), which previously caused HTTP 400.
 *
 * License activation is driven by MHDC Stripe webhooks. The admin returns to
 * Telehealth Settings in the original window and clicks Refresh status.
 *
 * @package OpenEMR
 */

declare(strict_types=1);

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, no-cache, must-revalidate');
http_response_code(200);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Telehealth trial started</title>
    <style>
        :root {
            color-scheme: light dark;
            --bg: #f4f6f8;
            --card: #ffffff;
            --text: #1f2933;
            --muted: #52606d;
            --ok: #0f7b3a;
            --ok-bg: #e3f9e5;
            --border: #d9e2ec;
            --btn: #0b6bcb;
            --btn-text: #ffffff;
        }
        @media (prefers-color-scheme: dark) {
            :root {
                --bg: #111827;
                --card: #1f2937;
                --text: #f3f4f6;
                --muted: #9ca3af;
                --ok: #6ee7b7;
                --ok-bg: #064e3b;
                --border: #374151;
                --btn: #3b82f6;
            }
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif;
            background: var(--bg);
            color: var(--text);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
        }
        .card {
            width: 100%;
            max-width: 34rem;
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 1.75rem;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
        }
        h1 {
            margin: 0 0 0.75rem;
            font-size: 1.5rem;
            line-height: 1.25;
        }
        .badge {
            display: inline-block;
            margin-bottom: 1rem;
            padding: 0.35rem 0.7rem;
            border-radius: 999px;
            background: var(--ok-bg);
            color: var(--ok);
            font-size: 0.85rem;
            font-weight: 600;
        }
        p {
            margin: 0 0 0.9rem;
            color: var(--muted);
            line-height: 1.5;
        }
        ol {
            margin: 0 0 1.25rem;
            padding-left: 1.25rem;
            color: var(--muted);
            line-height: 1.55;
        }
        .actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.75rem;
        }
        button {
            appearance: none;
            border-radius: 8px;
            border: 0;
            padding: 0.65rem 1rem;
            font: inherit;
            font-weight: 600;
            cursor: pointer;
            background: var(--btn);
            color: var(--btn-text);
        }
    </style>
</head>
<body>
<main class="card">
    <div class="badge">Checkout complete</div>
    <h1>Your 14-day telehealth trial has started</h1>
    <p>
        Stripe accepted your payment method. There is nothing more to do on this page.
        Telehealth unlock is confirmed from OpenEMR after My Health Data Connect
        finishes processing the Stripe webhook.
    </p>
    <ol>
        <li>Return to the original OpenEMR window (Module Manager / Telehealth Settings).</li>
        <li>Click <strong>Refresh status</strong>.</li>
        <li>When status shows free trial active or active, meetings unlock.</li>
        <li>You can close this tab afterward.</li>
    </ol>
    <div class="actions">
        <button type="button" onclick="window.close()">Close this window</button>
    </div>
</main>
</body>
</html>
