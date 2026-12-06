<?php

namespace Tests\Feature;

use App\Http\Middleware\SecurityHeaders;
use App\Models\Member;
use App\Models\User;
use App\Notifications\MemberLoginCodeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PublicSiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_page_explains_services_and_links_member_sign_in_and_policies(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('ANKOLE WOMEN AND YOUTH ENTREPRENEURS SACCO (AWOYE)')
            ->assertSee(config('sacco.public.name'))
            ->assertSee('Built in Uganda')
            ->assertSeeText('Member & savings records')
            ->assertSeeText('Loan management')
            ->assertSee('PLANNED ROADMAP')
            ->assertSee('NOT AVAILABLE IN THIS BUILD')
            ->assertSee('Privacy')
            ->assertSee('Website terms')
            ->assertSee(route('member.login'))
            ->assertSee(route('staff.login'))
            ->assertSee(route('system-admin.login'));

        $this->get(route('privacy'))
            ->assertOk()
            ->assertSee('DRAFT — SACCO AND LEGAL REVIEW REQUIRED')
            ->assertSee(config('sacco.public.privacy_contact'))
            ->assertSee('Add registered SACCO legal name');
        $this->get(route('terms'))
            ->assertOk()
            ->assertSee('APPROVAL REQUIRED');
    }

    public function test_public_layout_advertises_the_installable_pwa_assets(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('<link rel="manifest" href="'.asset('manifest.json').'">', false)
            ->assertSee('<link rel="apple-touch-icon" href="'.asset('images/icons/icon-192.png').'">', false)
            ->assertSee('apple-mobile-web-app-capable', false)
            ->assertSee('navigator.serviceWorker.register', false);

        $manifest = json_decode(
            file_get_contents(public_path('manifest.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        $this->assertSame('/', $manifest['start_url']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame([
            ['size' => '192x192', 'width' => 192, 'height' => 192],
            ['size' => '512x512', 'width' => 512, 'height' => 512],
        ], array_map(function (array $icon): array {
            $dimensions = getimagesize(public_path(ltrim($icon['src'], '/')));

            return [
                'size' => $icon['sizes'],
                'width' => $dimensions[0],
                'height' => $dimensions[1],
            ];
        }, $manifest['icons']));
    }

    public function test_security_headers_are_applied_and_hsts_requires_production_https(): void
    {
        $response = $this->get(route('home'))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader(
                'Content-Security-Policy',
                "base-uri 'self'; object-src 'none'; frame-ancestors 'none'",
            );
        $this->assertFalse($response->baseResponse->headers->has('Strict-Transport-Security'));

        $previousEnvironment = $this->app['env'];
        $this->app['env'] = 'production';
        try {
            $secureResponse = app(SecurityHeaders::class)->handle(
                Request::create('https://localhost/'),
                fn () => new Response('OK'),
            );
            $this->assertSame(
                'max-age=31536000',
                $secureResponse->headers->get('Strict-Transport-Security'),
            );
        } finally {
            $this->app['env'] = $previousEnvironment;
        }
    }

    public function test_public_login_form_uses_https_when_served_behind_a_trusted_proxy(): void
    {
        TrustProxies::at('127.0.0.1');
        TrustProxies::withHeaders(Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);

        $this->withServerVariables([
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ])->get(route('home'))
            ->assertOk()
            ->assertSee('action="https://', false)
            ->assertSee('/member/login"', false);

        TrustProxies::flushState();
    }

    public function test_member_sign_in_uses_member_number_pin_and_email_code_on_new_devices(): void
    {
        Notification::fake();
        $member = Member::create([
            'member_no' => 'M-PUBLIC-LOGIN',
            'full_name' => 'Member Login Test',
            'joined_at' => '2026-10-20',
        ]);
        $user = User::factory()->create([
            'email' => 'portal-login@example.test',
            'password' => Hash::make('839274'),
            'role' => 'member',
            'is_active' => true,
            'password_setup_required' => false,
            'email_verified_at' => now(),
            'member_id' => $member->id,
        ]);

        $this->post(route('member.login'), [
            'member_number' => $member->member_no,
            'pin' => 'member-login-password',
        ])->assertSessionHasErrors('pin');
        $this->post(route('member.login'), [
            'member_number' => $member->member_no,
            'pin' => '839274',
        ])->assertRedirect(route('member.login-code.show'));

        Notification::assertSentTo($user, MemberLoginCodeNotification::class);
        $notification = Notification::sent($user, MemberLoginCodeNotification::class)->first();
        preg_match('/\b(\d{6})\b/', $notification->toMail($user)->introLines[0], $matches);
        $this->post(route('member.login-code.verify'), ['code' => $matches[1]])
            ->assertRedirect(route('portal.home'))
            ->assertCookie('sacco_member_device');

        $this->assertAuthenticatedAs($user);
    }

    public function test_staff_cannot_sign_in_through_member_login(): void
    {
        $staff = User::factory()->create([
            'role' => 'registrar',
            'is_active' => true,
            'password' => Hash::make('staff-login-password'),
        ]);

        $this->from(route('home'))->post(route('member.login'), [
            'member_number' => 'M-STAFF-LOGIN',
            'pin' => '839274',
        ])->assertSessionHasErrors('member_number');

        $this->assertGuest();
    }

    public function test_member_cannot_sign_in_through_staff_login(): void
    {
        $member = Member::create([
            'member_no' => 'M-STAFF-LOGIN',
            'full_name' => 'Staff Login Test',
            'joined_at' => '2026-10-20',
        ]);
        $user = User::factory()->create([
            'email' => 'member-only@example.test',
            'password' => Hash::make('839274'),
            'role' => 'member',
            'is_active' => true,
            'password_setup_required' => false,
            'email_verified_at' => now(),
            'member_id' => $member->id,
        ]);

        $this->from(route('staff.login'))->post(route('staff.login.submit'), [
            'tenant_code' => 'ASIFIWE',
            'email' => $user->email,
            'password' => 'member-login-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_closed_or_unlinked_member_accounts_cannot_sign_in(): void
    {
        $closedMember = Member::create([
            'member_no' => 'M-CLOSED-LOGIN',
            'full_name' => 'Closed Member',
            'status' => 'closed',
            'joined_at' => '2026-10-20',
        ]);
        $closedUser = User::factory()->create([
            'email' => 'closed-member@example.test',
            'password' => Hash::make('member-login-password'),
            'role' => 'member',
            'is_active' => true,
            'password_setup_required' => false,
            'email_verified_at' => now(),
            'member_id' => $closedMember->id,
        ]);
        $unlinkedUser = User::factory()->create([
            'email' => 'unlinked-member@example.test',
            'password' => Hash::make('member-login-password'),
            'role' => 'member',
            'is_active' => true,
            'password_setup_required' => false,
            'email_verified_at' => now(),
        ]);

        foreach ([$closedUser, $unlinkedUser] as $user) {
            $this->from(route('home'))->post(route('member.login'), [
                'member_number' => $user->member_id ? 'M-CLOSED-LOGIN' : 'M-NO-LINK',
                'pin' => '839274',
            ])->assertSessionHasErrors('member_number');
            $this->assertGuest();
        }
    }
}
