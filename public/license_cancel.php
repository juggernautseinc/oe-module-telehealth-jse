<?php

/**
 * Stripe Checkout cancel return page.
 *
 * Standalone HTML only — do not bootstrap OpenEMR here. Stripe may return the
 * browser here in a new window without an OpenEMR session cookie.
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
    <title>Telehealth checkout canceled</title>
    <style>
        :root {
            color-scheme: light dark;
            --bg: #f4f6f8;
            --card: #ffffff;
            --text: #1f2933;
            --muted: #52606d;
            --info: #0b6bcb;
            --info-bg: #e6f2ff;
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
                --info: #93c5fd;
                --info-bg: #1e3a5f;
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
            background: var(--info-bg);
            color: var(--info);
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
    <div class="badge">Checkout canceled</div>
    <h1>No charge was made</h1>
    <p>
        You left Stripe Checkout before finishing. Your telehealth trial was not started.
    </p>
    <ol>
        <li>Return to the original OpenEMR window.</li>
        <li>Open Telehealth Settings.</li>
        <li>Click <strong>Start 14-day free trial</strong> again when ready.</li>
        <li>You can close this tab.</li>
    </ol>
    <button type="button" onclick="window.close()">Close this window</button>
</main>
</body>
</html>
