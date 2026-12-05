<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SupportTicketTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_can_submit_a_support_ticket_and_admin_can_update_it(): void
    {
        $admin = User::factory()->create([
            'role' => 'system_admin',
            'is_active' => true,
            'password' => Hash::make('administrator-password'),
        ]);
        $member = Member::query()->create([
            'tenant_id' => $admin->tenant_id,
            'member_no' => 'M-SUPPORT-001',
            'full_name' => 'Support Member',
            'phone' => '0700000001',
            'joined_at' => '2026-10-20',
            'status' => 'active',
        ]);
        $memberUser = User::factory()->create([
            'tenant_id' => $admin->tenant_id,
            'member_id' => $member->id,
            'role' => 'member',
            'email' => 'member.support@example.test',
            'is_active' => true,
            'password' => Hash::make('member-password-123'),
        ]);

        $this->actingAs($memberUser)
            ->post(route('portal.support.store'), [
                'category' => 'loan',
                'subject' => 'Loan payment question',
                'message' => 'I would like help understanding my scheduled payment dates and statement.',
                'priority' => 'high',
            ])
            ->assertRedirect();

        $ticket = DB::table('support_tickets')->where('member_id', $member->id)->first();
        $this->assertNotNull($ticket);
        $this->assertSame('Loan payment question', $ticket->subject);
        $this->assertSame('high', $ticket->priority);

        $this->get(route('portal.home'))
            ->assertOk()
            ->assertSee('Loan payment question')
            ->assertSee('HELP & SUPPORT', false);

        $this->flushSession();
        $this->actingAs($admin)
            ->get(route('support-tickets.index'))
            ->assertOk()
            ->assertSee('Loan payment question');

        $this->actingAs($admin)
            ->patch(route('support-tickets.update', $ticket->id), [
                'status' => 'in_progress',
                'priority' => 'urgent',
                'response' => 'We are reviewing the repayment schedule and will follow up.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('support_tickets', [
            'id' => $ticket->id,
            'status' => 'in_progress',
            'priority' => 'urgent',
        ]);
    }
}
