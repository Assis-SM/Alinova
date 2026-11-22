<?php

use App\Models\Membership;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Tests\Support\ScratchDatabase;
use Tests\Support\TenantFixture;
use Tests\Support\UserFixture;

/**
 * The GUC contract (D-06, D-09). These tests are the reason the isolation gate
 * in Phase 2 can be built at all: if the context leaked past a transaction, or
 * could be set by a controller, every later claim about RLS would be theatre.
 */
it('scopes the tenant guc to the transaction and leaves nothing behind', function () {
    ScratchDatabase::run(function (): void {
        $user = UserFixture::create(['email' => 'ctx@example.test']);
        $tenant = TenantFixture::tenant();
        TenantFixture::membership($user, $tenant);

        $context = app(TenantContext::class);

        $visible = $context->run(
            $tenant->id,
            $user->id,
            fn (): int => Membership::query()->count(),
        );

        expect($visible)->toBe(1)
            ->and($context->current())->toBeNull()
            ->and($context->user())->toBeNull();

        // The property Phase 2's pooled-connection scenario will attack: after
        // the transaction, the connection carries no tenant at all.
        $residual = DB::connection((string) config('alinova.connections.runtime'))
            ->selectOne("select current_setting('app.tenant_id', true) as value");

        expect($residual->value)->toBeIn([null, '']);
    });
});

it('cannot read another tenant rows even when asked for them directly', function () {
    ScratchDatabase::run(function (): void {
        $ana = UserFixture::create(['email' => 'ana@ctx.test']);
        $bruno = UserFixture::create(['email' => 'bruno@ctx.test']);
        $alfa = TenantFixture::tenant(['name' => 'Alfa Consultoria']);
        $beta = TenantFixture::tenant(['name' => 'Beta Consultoria']);

        TenantFixture::membership($ana, $alfa);
        TenantFixture::membership($bruno, $beta);

        $context = app(TenantContext::class);

        // Ana, inside Alfa's context, explicitly asks for Beta's rows. RLS
        // answers zero — not an application `where`, the policy itself.
        $foreign = $context->run(
            $alfa->id,
            $ana->id,
            fn (): int => Membership::query()->where('tenant_id', $beta->id)->count(),
        );

        $own = $context->run(
            $alfa->id,
            $ana->id,
            fn (): int => Membership::query()->where('tenant_id', $alfa->id)->count(),
        );

        expect($foreign)->toBe(0)->and($own)->toBe(1);
    });
});

it('hides a tenant row the user holds no membership in', function () {
    ScratchDatabase::run(function (): void {
        $ana = UserFixture::create(['email' => 'ana@hide.test']);
        $other = UserFixture::create(['email' => 'other@hide.test']);
        $alfa = TenantFixture::tenant(['name' => 'Alfa Oculta']);
        $beta = TenantFixture::tenant(['name' => 'Beta Oculta']);

        TenantFixture::membership($ana, $alfa);
        TenantFixture::membership($other, $beta);

        $context = app(TenantContext::class);

        // Signed in, no tenant selected: the membership-scoped policy still
        // lets Ana read the consultancy she belongs to...
        $ownTenant = $context->run(
            null,
            $ana->id,
            fn (): int => Tenant::query()->where('id', $alfa->id)->count(),
        );

        // ...and not the one she does not.
        $foreignTenant = $context->run(
            null,
            $ana->id,
            fn (): int => Tenant::query()->where('id', $beta->id)->count(),
        );

        expect($ownTenant)->toBe(1)->and($foreignTenant)->toBe(0);
    });
});

it('a pending membership does not expose the tenant row either', function () {
    ScratchDatabase::run(function (): void {
        $ana = UserFixture::create(['email' => 'ana@pending.test']);
        $alfa = TenantFixture::tenant(['name' => 'Alfa Aceita']);
        $beta = TenantFixture::tenant(['name' => 'Beta Convidada']);

        TenantFixture::membership($ana, $alfa);
        TenantFixture::membership($ana, $beta, null, ['status' => 'invited']);

        $context = app(TenantContext::class);

        // The policy requires an ACCEPTED membership, so an invitation does not
        // make the consultancy readable — the row stays invisible until the
        // invitee accepts (plan 01-06).
        $invitedTenant = $context->run(
            null,
            $ana->id,
            fn (): int => Tenant::query()->where('id', $beta->id)->count(),
        );

        $acceptedTenant = $context->run(
            null,
            $ana->id,
            fn (): int => Tenant::query()->where('id', $alfa->id)->count(),
        );

        expect($invitedTenant)->toBe(0)->and($acceptedTenant)->toBe(1);
    });
});
