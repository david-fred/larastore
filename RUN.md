# Larastore: how to run the project

## Start everything (open 4 terminal tabs, in the project folder)

Tab 1: web server
    php artisan serve

Tab 2: frontend (React and Tailwind)
    npm run dev

Tab 3: queue worker (sends order emails)
    php artisan queue:work

Tab 4: Stripe webhook listener (test mode, no --live)
    stripe listen --forward-to localhost:8000/stripe/webhook --events checkout.session.completed,charge.refunded

Open http://localhost:8000

## Check the webhook secret

Tab 4 prints a line like: Your webhook signing secret is whsec_...
If it differs from STRIPE_WEBHOOK_SECRET in .env, update .env, then run:
    php artisan config:clear

## Recover an order stuck on "Confirming payment"

1. Find the event ID:
    stripe events list --limit 5
   Copy the ID of the checkout.session.completed event (starts with evt_).

2. Resend it to your app:
    stripe events resend evt_XXXXXXXX

   If the CLI says "You're in live mode", run `stripe switch`, pick the sandbox, and retry.

3. Confirm in tinker:
    php artisan tinker
    App\Models\Order::latest()->first()->only(['reference', 'status']);

## After changing .env or config

    php artisan optimize:clear

## Tests and build

    php artisan test
    npm run build

## Ship (tests, build, commit, push)

    ./scripts/ship-money.sh

## Logs

    tail -f storage/logs/laravel.log

## Stop everything

Press Ctrl+C in each tab.

## Troubleshooting

- Page won't load: tab 1 (php artisan serve) isn't running.
- Styles look plain or Vite errors: tab 2 (npm run dev) isn't running, or run `npm run build` to see the error.
- Emails don't appear: tab 3 (queue:work) isn't running. Failed jobs: php artisan queue:failed
- Success page stuck: tab 4 wasn't running during payment. Recover the order (above).
