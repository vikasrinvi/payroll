<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Connecting | {{ config('payroll.defaults.app_name', 'Baidyanath Payroll') }}</title>
    <style>
        :root {
            --accent: {{ config('payroll.defaults.accent_color', '#d93d2f') }};
            --ink: #2f2b3d;
            --muted: #6f6b7d;
            --line: #eadfdd;
            --soft: #fff6f4;
        }

        * {
            box-sizing: border-box;
        }

        body {
            align-items: center;
            background:
                radial-gradient(circle at 15% 10%, rgba(217, 61, 47, .14), transparent 28%),
                linear-gradient(135deg, #fff 0%, #fff8f6 44%, #f8f7fa 100%);
            color: var(--ink);
            display: flex;
            font-family: Inter, Segoe UI, Arial, sans-serif;
            justify-content: center;
            margin: 0;
            min-height: 100vh;
            padding: 24px;
        }

        .maintenance {
            background: rgba(255, 255, 255, .92);
            border: 1px solid var(--line);
            border-radius: 18px;
            box-shadow: 0 24px 70px rgba(47, 43, 61, .14);
            display: grid;
            gap: 34px;
            grid-template-columns: minmax(0, 1.05fr) minmax(280px, .95fr);
            max-width: 1040px;
            overflow: hidden;
            padding: 34px;
            width: 100%;
        }

        .brand {
            display: flex;
            margin-bottom: 58px;
        }

        .brand img {
            height: auto;
            max-height: 62px;
            max-width: 240px;
            object-fit: contain;
        }

        .eyebrow {
            align-items: center;
            color: var(--accent);
            display: inline-flex;
            font-size: 13px;
            font-weight: 700;
            gap: 10px;
            letter-spacing: .08em;
            margin-bottom: 18px;
            text-transform: uppercase;
        }

        .pulse {
            animation: pulse 1.2s ease-in-out infinite;
            background: var(--accent);
            border-radius: 50%;
            height: 10px;
            width: 10px;
        }

        h1 {
            font-size: clamp(34px, 5vw, 58px);
            letter-spacing: 0;
            line-height: 1.05;
            margin: 0 0 18px;
        }

        p {
            color: var(--muted);
            font-size: 18px;
            line-height: 1.65;
            margin: 0;
            max-width: 590px;
        }

        .status-row {
            display: grid;
            gap: 14px;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            margin-top: 34px;
        }

        .status-card {
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 12px;
            padding: 16px;
        }

        .status-card strong {
            color: var(--ink);
            display: block;
            font-size: 14px;
            margin-bottom: 5px;
        }

        .status-card span {
            color: var(--muted);
            display: block;
            font-size: 13px;
            line-height: 1.4;
        }

        .visual {
            align-items: center;
            background: linear-gradient(160deg, var(--soft), #fff);
            border: 1px solid var(--line);
            border-radius: 16px;
            display: flex;
            justify-content: center;
            min-height: 430px;
            padding: 28px;
            position: relative;
        }

        .visual img {
            max-height: 350px;
            max-width: 100%;
            object-fit: contain;
        }

        .badge {
            background: #fff;
            border: 1px solid var(--line);
            border-radius: 999px;
            bottom: 24px;
            box-shadow: 0 12px 32px rgba(47, 43, 61, .12);
            color: var(--accent);
            font-size: 14px;
            font-weight: 700;
            left: 24px;
            padding: 10px 15px;
            position: absolute;
        }

        @keyframes pulse {
            0%, 100% {
                opacity: .45;
                transform: scale(.85);
            }
            50% {
                opacity: 1;
                transform: scale(1.1);
            }
        }

        @media (max-width: 820px) {
            .maintenance {
                grid-template-columns: 1fr;
                padding: 24px;
            }

            .brand {
                margin-bottom: 36px;
            }

            .status-row {
                grid-template-columns: 1fr;
            }

            .visual {
                min-height: 300px;
            }
        }
    </style>
</head>
<body>
    <main class="maintenance" role="main">
        <section>
            <div class="brand">
                <img src="{{ asset(config('payroll.defaults.logo_path', 'brand/baidyanath-logo.png')) }}" alt="Baidyanath">
            </div>

            <div class="eyebrow"><span class="pulse"></span>System maintenance</div>
            <h1>Connecting to {{ config('payroll.defaults.app_name', 'Baidyanath Payroll') }}</h1>
            <p>
                Payroll services are temporarily paused while we update the system.
                Please try again in a few minutes. Your attendance, leave, and salary data remain safe.
            </p>

            <div class="status-row">
                <div class="status-card">
                    <strong>Status</strong>
                    <span>Maintenance mode is active</span>
                </div>
                <div class="status-card">
                    <strong>Data</strong>
                    <span>Records are protected</span>
                </div>
                <div class="status-card">
                    <strong>Next step</strong>
                    <span>Refresh after some time</span>
                </div>
            </div>
        </section>

        <section class="visual" aria-label="Payroll system illustration">
            <img src="{{ asset('brand/baidyanath-auth.svg') }}" alt="">
            <div class="badge">Payroll will be back shortly</div>
        </section>
    </main>
</body>
</html>
