<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\MemberCustomField;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\MemberAccessSetupNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class MemberCustomFieldsTest extends TestCase
{
    use RefreshDatabase;

    public function test_system_admin_can_configure_a_select_field_for_member_registration(): void
    {
        $admin = User::factory()->create(['role' => 'system_admin', 'is_active' => true]);

        $this->actingAs($admin)
            ->get(route('settings.member-fields.index'))
            ->assertOk()
            ->assertSee('Client registration fields');

        $this->post(route('settings.member-fields.store'), [
            'label' => 'Preferred language',
            'type' => 'select',
            'is_required' => '1',
            'options' => "Runyankole\nEnglish",
        ])->assertRedirect(route('settings.member-fields.index'));

        $field = MemberCustomField::query()->where('key', 'preferred-language')->firstOrFail();
        $this->assertSame(['Runyankole', 'English'], $field->options);
        $this->assertTrue($field->is_required);

        $this->get(route('members.create'))
            ->assertOk()
            ->assertSee('Preferred language')
            ->assertSee('Runyankole')
            ->assertSee('English');
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $admin->id,
            'action' => 'member.custom_field.created',
            'subject_id' => $field->id,
        ]);
    }

    public function test_custom_member_values_are_validated_encrypted_and_hidden_from_roles_without_identity_access(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => 'system_admin', 'is_active' => true]);
        MemberCustomField::factory()->create([
            'tenant_id' => $admin->tenant_id,
            'key' => 'preferred-language',
            'label' => 'Preferred language',
            'type' => 'select',
            'options' => ['Runyankole', 'English'],
            'is_required' => true,
        ]);

        $this->actingAs($admin)->post(route('members.store'), [
            'member_no' => 'CUSTOM-001',
            'full_name' => 'Custom Field Member',
            'email' => 'custom.member@example.test',
            'phone' => '0700000001',
            'custom_fields' => [
                'preferred-language' => 'English',
                'unconfigured-value' => 'must not be stored',
            ],
        ])->assertRedirect();

        $member = Member::query()->where('full_name', 'Custom Field Member')->firstOrFail();
        $this->assertSame(['preferred-language' => 'English'], $member->custom_fields);
        $this->assertStringNotContainsString(
            'English',
            (string) DB::table('members')->where('id', $member->id)->value('custom_fields'),
        );
        $this->assertStringNotContainsString(
            'must not be stored',
            (string) DB::table('members')->where('id', $member->id)->value('custom_fields'),
        );
        Notification::assertSentTo(
            User::query()->where('email', 'custom.member@example.test')->firstOrFail(),
            MemberAccessSetupNotification::class,
        );

        $this->get(route('members.show', $member))
            ->assertOk()
            ->assertSee('Preferred language')
            ->assertSee('English');

        $cashier = User::factory()->create([
            'tenant_id' => $admin->tenant_id,
            'role' => 'cashier',
            'is_active' => true,
        ]);
        $this->actingAs($cashier)
            ->get(route('members.show', $member))
            ->assertOk()
            ->assertDontSee('Preferred language')
            ->assertDontSee('English');
    }

    public function test_invalid_custom_field_value_does_not_create_a_member(): void
    {
        $admin = User::factory()->create(['role' => 'system_admin', 'is_active' => true]);
        MemberCustomField::factory()->create([
            'tenant_id' => $admin->tenant_id,
            'key' => 'preferred-language',
            'label' => 'Preferred language',
            'type' => 'select',
            'options' => ['Runyankole', 'English'],
            'is_required' => true,
        ]);

        $this->actingAs($admin)->post(route('members.store'), [
            'member_no' => 'CUSTOM-INVALID',
            'full_name' => 'Invalid Custom Field Member',
            'email' => 'invalid.custom.member@example.test',
            'phone' => '0700000002',
            'custom_fields' => ['preferred-language' => 'French'],
        ])->assertSessionHasErrors('custom_fields.preferred-language');

        $this->assertDatabaseMissing('members', ['member_no' => 'CUSTOM-INVALID']);
        $this->assertDatabaseMissing('users', ['email' => 'invalid.custom.member@example.test']);
    }

    public function test_only_system_admin_can_manage_fields_and_field_binding_is_tenant_scoped(): void
    {
        $admin = User::factory()->create(['role' => 'system_admin', 'is_active' => true]);
        $cashier = User::factory()->create([
            'tenant_id' => $admin->tenant_id,
            'role' => 'cashier',
            'is_active' => true,
        ]);
        $otherTenant = Tenant::query()->create([
            'code' => 'OTHER',
            'name' => 'Other SACCO',
            'currency' => 'UGX',
        ]);
        $otherTenantField = MemberCustomField::factory()->create([
            'tenant_id' => $otherTenant->id,
            'key' => 'other-field',
            'label' => 'Other field',
        ]);

        $this->actingAs($cashier)
            ->get(route('settings.member-fields.index'))
            ->assertForbidden();

        $this->actingAs($admin)
            ->patch(route('settings.member-fields.status', $otherTenantField), ['is_active' => '0'])
            ->assertNotFound();

        $this->assertTrue($otherTenantField->fresh()->is_active);
    }

    public function test_deactivating_a_field_hides_it_from_new_registration_without_deleting_existing_values(): void
    {
        $admin = User::factory()->create(['role' => 'system_admin', 'is_active' => true]);
        $field = MemberCustomField::factory()->create([
            'tenant_id' => $admin->tenant_id,
            'key' => 'membership-category',
            'label' => 'Membership category',
            'type' => 'text',
        ]);
        $member = Member::query()->create([
            'member_no' => 'CUSTOM-002',
            'full_name' => 'Historical Custom Field Member',
            'joined_at' => today()->toDateString(),
            'custom_fields' => ['membership-category' => 'Youth'],
        ]);

        $this->actingAs($admin)
            ->patch(route('settings.member-fields.status', $field), ['is_active' => '0'])
            ->assertRedirect(route('settings.member-fields.index'));

        $this->get(route('members.create'))
            ->assertOk()
            ->assertDontSee('Membership category');
        $this->get(route('members.show', $member))
            ->assertOk()
            ->assertSee('Membership category')
            ->assertSee('Youth');
        $this->assertSame(['membership-category' => 'Youth'], $member->fresh()->custom_fields);
    }

    public function test_custom_field_values_are_escaped_on_member_profiles(): void
    {
        $admin = User::factory()->create(['role' => 'system_admin', 'is_active' => true]);
        MemberCustomField::factory()->create([
            'tenant_id' => $admin->tenant_id,
            'key' => 'member-note',
            'label' => 'Member note',
            'type' => 'text',
        ]);
        $member = Member::query()->create([
            'member_no' => 'CUSTOM-XSS',
            'full_name' => 'Escaped Custom Field Member',
            'joined_at' => today()->toDateString(),
            'custom_fields' => ['member-note' => '<script>alert(1)</script>'],
        ]);

        $this->actingAs($admin)
            ->get(route('members.show', $member))
            ->assertOk()
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }
}
