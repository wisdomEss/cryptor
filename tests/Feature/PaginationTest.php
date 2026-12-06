<?php

namespace Tests\Feature;

use App\Models\FileSigned;
use App\Models\KeyPair;
use App\Models\Signature;
use App\Models\SignatureVerification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Les listes sont paginées côté serveur ; les compteurs affichés en tête viennent de
 * la base (ils portaient avant sur le tableau complet envoyé au navigateur).
 */
class PaginationTest extends TestCase
{
    use RefreshDatabase;

    public function test_key_list_is_paginated_and_counts_cover_every_page(): void
    {
        $user = User::factory()->create();
        KeyPair::factory()->count(20)->for($user)->create(['is_active' => true, 'is_revoked' => false]);

        $page = $this->actingAs($user)->get(route('keys.index'))->assertOk();
        $props = $page->viewData('page')['props'];

        $this->assertCount(15, $props['keys']);
        $this->assertSame(2, $props['pagination']['last_page']);
        $this->assertSame(20, $props['pagination']['total']);
        $this->assertSame(20, $props['stats']['total']);
        $this->assertSame(20, $props['stats']['active']);

        $second = $this->actingAs($user)->get(route('keys.index', ['page' => 2]))->assertOk();
        $this->assertCount(5, $second->viewData('page')['props']['keys']);
    }

    public function test_signature_list_is_paginated_with_server_side_counts(): void
    {
        $user = User::factory()->create();
        Signature::factory()->count(15)->for($user, 'signer')->create();
        Signature::factory()->count(2)->for($user, 'signer')->create(['revoked_at' => now(), 'validation_status' => 'revoked']);
        Signature::factory()->for($user, 'signer')
            ->for(KeyPair::factory()->for($user)->create(['is_revoked' => true, 'revoked_at' => now()]), 'keyPair')
            // La plus récente : elle est sur la première page (sinon l'ordre entre dates égales décide).
            ->create(['signed_at' => now()->addMinute()]);
        Signature::factory()->count(2)->for($user, 'signer')
            ->for(FileSigned::factory()->create(['expires_at' => now()->subDay()]), 'file')->create();

        $props = $this->actingAs($user)->get(route('signatures.index'))->assertOk()
            ->viewData('page')['props'];

        $this->assertCount(15, $props['signatures']);
        $this->assertSame(20, $props['pagination']['total']);
        $this->assertSame(['total' => 20, 'valid' => 15, 'revoked' => 3, 'expired' => 2], $props['stats']);
        $this->assertContains('key_revoked', array_column($props['signatures'], 'status'));
    }

    public function test_filtered_signature_lists_keep_their_own_counts(): void
    {
        $user = User::factory()->create();
        Signature::factory()->count(3)->for($user, 'signer')->create(['revoked_at' => now(), 'validation_status' => 'revoked']);
        Signature::factory()->count(4)->for($user, 'signer')->create();

        $props = $this->actingAs($user)->get(route('signatures.revoked'))->assertOk()
            ->viewData('page')['props'];

        $this->assertSame('revoked', $props['type']);
        $this->assertSame(3, $props['stats']['total']);
        $this->assertCount(3, $props['signatures']);
    }

    public function test_revoked_key_list_is_paginated(): void
    {
        $user = User::factory()->create();
        KeyPair::factory()->count(17)->for($user)->create([
            'is_revoked' => true,
            'is_active' => false,
            'is_default' => false,
            'revoked_at' => now(),
        ]);

        $props = $this->actingAs($user)->get(route('keys.revoked'))->assertOk()
            ->viewData('page')['props'];

        $this->assertCount(15, $props['keys']);
        $this->assertSame(17, $props['pagination']['total']);
    }

    public function test_a_user_never_sees_another_users_rows_in_a_paginated_list(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        Signature::factory()->count(5)->for($other, 'signer')->create();
        Signature::factory()->count(2)->for($user, 'signer')->create();

        $props = $this->actingAs($user)->get(route('signatures.index'))->assertOk()
            ->viewData('page')['props'];

        $this->assertSame(2, $props['pagination']['total']);
        $this->assertSame(2, $props['stats']['total']);
    }

    public function test_signature_list_no_longer_ships_the_cms_container(): void
    {
        $user = User::factory()->create();
        Signature::factory()->for($user, 'signer')->create();

        $props = $this->actingAs($user)->get(route('signatures.index'))->assertOk()
            ->viewData('page')['props'];

        $this->assertArrayNotHasKey('signature_value', $props['signatures'][0]);
    }

    public function test_verification_counts_cover_every_page_not_only_the_one_displayed(): void
    {
        $user = User::factory()->create();
        $signature = Signature::factory()->for($user, 'signer')->create();
        SignatureVerification::factory()->count(16)->create(['signature_id' => $signature->id, 'result' => true]);
        SignatureVerification::factory()->count(4)->create(['signature_id' => $signature->id, 'result' => false, 'is_public_verification' => true]);

        $props = $this->actingAs($user)->get(route('verifications.index'))->assertOk()
            ->viewData('page')['props'];

        $this->assertCount(15, $props['verifications']);
        $this->assertSame(20, $props['pagination']['total']);
        $this->assertSame(['valid' => 16, 'invalid' => 4, 'public' => 4], $props['stats']);

        // Les compteurs suivent les filtres, comme la liste.
        $filtered = $this->actingAs($user)->get(route('verifications.index', ['result' => 'invalid']))
            ->viewData('page')['props'];
        $this->assertSame(['valid' => 0, 'invalid' => 4, 'public' => 4], $filtered['stats']);
    }

    public function test_verification_page_size_is_bounded(): void
    {
        $user = User::factory()->create();

        $props = $this->actingAs($user)->get(route('verifications.index', ['per_page' => 1000000]))->assertOk()
            ->viewData('page')['props'];

        $this->assertSame(100, $props['pagination']['per_page']);
    }

    public function test_dates_are_sent_with_their_time_zone_so_the_browser_shows_local_time(): void
    {
        // Une date sans fuseau (« 2026-12-06 12:21 ») s'afficherait à l'heure du serveur.
        $iso = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/';
        $user = User::factory()->create();
        $key = KeyPair::factory()->for($user)->create(['valid_to' => now()->addYear(), 'last_used' => now()]);
        Signature::factory()->for($user, 'signer')->create(['signed_at' => now()]);
        KeyPair::factory()->for($user)->create(['is_revoked' => true, 'revoked_at' => now()]);

        $keys = $this->actingAs($user)->get(route('keys.index'))->viewData('page')['props']['keys'];
        $listed = collect($keys)->firstWhere('id', $key->id);
        $this->assertMatchesRegularExpression($iso, $listed['valid_to']);

        $detail = $this->actingAs($user)->get(route('keys.show', $key))->viewData('page')['props'];
        $detail = $detail['key'] ?? $detail['keyData'] ?? $detail;
        foreach (['valid_to', 'created_at', 'last_used'] as $field) {
            $this->assertMatchesRegularExpression($iso, $detail[$field], $field);
        }

        $signatures = $this->actingAs($user)->get(route('signatures.index'))->viewData('page')['props']['signatures'];
        $this->assertMatchesRegularExpression($iso, $signatures[0]['signed_at']);

        $revoked = $this->actingAs($user)->get(route('keys.revoked'))->viewData('page')['props']['keys'];
        $this->assertMatchesRegularExpression($iso, $revoked[0]['revoked_at']);
    }
}
