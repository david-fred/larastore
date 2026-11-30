#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."

echo "==> 1/6 Fixing the registration test (adds the customer role it needs)"
cat > tests/Feature/Auth/RegistrationTest.php <<'PHP'
<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The register controller assigns this role, so the test database needs it
        Role::firstOrCreate(['name' => 'customer']);
    }

    public function test_registration_screen_can_be_rendered(): void
    {
        $this->get('/register')->assertStatus(200);
    }

    public function test_new_users_can_register(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));
    }
}
PHP

echo "==> 2/6 Clearing caches and running migrations"
php artisan optimize:clear
php artisan migrate

echo "==> 3/6 Running the test suite (stops here if any test fails)"
php artisan test

echo "==> 4/6 Checking the Stripe amount log"
if grep -q "Stripe amount mismatch" storage/logs/laravel.log 2>/dev/null; then
    echo "Found mismatch entries:"
    grep "Stripe amount mismatch" storage/logs/laravel.log | tail -n 5
    read -r -p "Commit anyway? [y/N] " answer
    [[ "$answer" =~ ^[Yy]$ ]] || { echo "Stopped. Nothing committed."; exit 1; }
else
    echo "No mismatches found."
fi

echo "==> 5/6 Checking the production build (stops here if TypeScript fails)"
npm run build

echo "==> 6/6 Committing and pushing"
git add .
git reset -q -- database/backup-before-cents.sqlite 2>/dev/null || true
git status --short

if git diff --cached --quiet; then
    echo "Nothing new to commit."
else
    git commit -m "Store money as integer cents, add exact Money helper, wrap product writes in transactions"
    git push
    echo "Pushed."
fi
