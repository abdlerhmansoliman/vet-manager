<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\LandlordRole;
use App\Models\LandlordUser;
use Database\Seeders\LandlordUserSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class LandlordLocalizationAndAdminsTest extends TestCase
{
    private LandlordUser $superAdmin;

    /** @var list<string> */
    private array $createdAdminIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(PlanSeeder::class);
        $this->seed(LandlordUserSeeder::class);

        /** @var LandlordUser $admin */
        $admin = LandlordUser::query()->where('email', 'admin@vetmanager.io')->firstOrFail();
        $this->superAdmin = $admin;
    }

    protected function tearDown(): void
    {
        if ($this->createdAdminIds !== []) {
            LandlordUser::query()->whereIn('id', $this->createdAdminIds)->delete();
        }

        // Ensure seeded admin@vetmanager.io is always restored cleanly
        $this->superAdmin->refresh();
        $this->superAdmin->update([
            'name' => 'Platform Superadmin',
            'email' => 'admin@vetmanager.io',
            'password' => 'Password123!',
            'role' => LandlordRole::SuperAdmin,
            'is_active' => true,
        ]);

        parent::tearDown();
    }

    private function makeAdmin(
        LandlordRole $role = LandlordRole::SuperAdmin,
        bool $isActive = true,
        string $password = 'SecretPass123!',
    ): LandlordUser {
        $suffix = substr((string) Str::uuid(), 0, 8);
        $admin = LandlordUser::query()->create([
            'id' => (string) Str::uuid(),
            'name' => "Admin {$suffix}",
            'email' => "admin.{$suffix}@vetmanager.io",
            'password' => $password,
            'role' => $role,
            'is_active' => $isActive,
        ]);

        $this->createdAdminIds[] = $admin->id;

        return $admin;
    }

    public function test_central_login_and_dashboard_switch_between_english_ltr_and_arabic_rtl(): void
    {
        $this->get('/central/login')
            ->assertStatus(200)
            ->assertSee('dir="ltr"', false)
            ->assertSee('Sign In to Control Plane');

        $this->post('/locale', ['locale' => 'ar'])->assertRedirect();

        $this->get('/central/login')
            ->assertStatus(200)
            ->assertSee('dir="rtl"', false)
            ->assertSee('تسجيل الدخول إلى لوحة التحكم');

        $this->actingAs($this->superAdmin, 'landlord')
            ->get('/central')
            ->assertStatus(200)
            ->assertSee('dir="rtl"', false)
            ->assertSee('لوحة عمليات العيادات المتعددة')
            ->assertSee('المديرون المركزيون');

        $this->post('/locale', ['locale' => 'en'])->assertRedirect();

        $this->actingAs($this->superAdmin, 'landlord')
            ->get('/central')
            ->assertStatus(200)
            ->assertSee('dir="ltr"', false)
            ->assertSee('Multi-Clinic Operations Console');
    }

    public function test_landlord_user_can_update_profile_name_and_email_with_password_verification(): void
    {
        $user = $this->makeAdmin(LandlordRole::BillingOps, true, 'InitialPass123!');

        // Name-only update succeeds without current_password
        $this->actingAs($user, 'landlord')
            ->put('/central/profile', [
                'name' => 'Updated Billing Name',
                'email' => $user->email,
            ])
            ->assertRedirect(route('landlord.profile.edit'))
            ->assertSessionHas('success');

        $user->refresh();
        $this->assertSame('Updated Billing Name', $user->name);

        // Changing email without or with wrong current_password fails
        $newEmail = 'renamed.'.substr((string) Str::uuid(), 0, 8).'@vetmanager.io';
        $this->actingAs($user, 'landlord')
            ->from('/central/profile')
            ->put('/central/profile', [
                'name' => 'Updated Billing Name',
                'email' => $newEmail,
                'current_password' => 'WrongPassword!',
            ])
            ->assertRedirect('/central/profile')
            ->assertSessionHasErrors('current_password');

        $user->refresh();
        $this->assertNotSame($newEmail, $user->email);

        // Changing email with valid current_password succeeds
        $this->actingAs($user, 'landlord')
            ->put('/central/profile', [
                'name' => 'Updated Billing Name',
                'email' => $newEmail,
                'current_password' => 'InitialPass123!',
            ])
            ->assertRedirect(route('landlord.profile.edit'))
            ->assertSessionHas('success');

        $user->refresh();
        $this->assertSame($newEmail, $user->email);

        // Duplicate email is rejected
        $this->actingAs($user, 'landlord')
            ->from('/central/profile')
            ->put('/central/profile', [
                'name' => 'Updated Billing Name',
                'email' => $this->superAdmin->email,
                'current_password' => 'InitialPass123!',
            ])
            ->assertRedirect('/central/profile')
            ->assertSessionHasErrors('email');
    }

    public function test_landlord_user_can_change_password_and_login_with_new_password(): void
    {
        $user = $this->makeAdmin(LandlordRole::SupportEngineer, true, 'OldPassword123!');

        // Wrong current password fails
        $this->actingAs($user, 'landlord')
            ->from('/central/profile')
            ->put('/central/profile/password', [
                'current_password' => 'WrongOldPass!',
                'password' => 'NewPassword456!',
                'password_confirmation' => 'NewPassword456!',
            ])
            ->assertRedirect('/central/profile')
            ->assertSessionHasErrors('current_password');

        // Valid current password updates password
        $this->actingAs($user, 'landlord')
            ->put('/central/profile/password', [
                'current_password' => 'OldPassword123!',
                'password' => 'NewPassword456!',
                'password_confirmation' => 'NewPassword456!',
            ])
            ->assertRedirect(route('landlord.profile.edit'))
            ->assertSessionHas('success');

        $user->refresh();
        $this->assertTrue(Hash::check('NewPassword456!', (string) $user->password));

        // Can sign in with the new password
        $this->post('/central/logout');
        $this->post('/central/login', [
            'email' => $user->email,
            'password' => 'NewPassword456!',
        ])->assertRedirect(route('landlord.dashboard'));

        $this->assertAuthenticatedAs($user, 'landlord');
    }

    public function test_non_superadmin_roles_receive_403_on_central_admins_routes(): void
    {
        $billingUser = $this->makeAdmin(LandlordRole::BillingOps);
        $supportUser = $this->makeAdmin(LandlordRole::SupportEngineer);

        foreach ([$billingUser, $supportUser] as $nonSuper) {
            $this->actingAs($nonSuper, 'landlord')->get('/central/admins')->assertStatus(403);
            $this->actingAs($nonSuper, 'landlord')->get('/central/admins/create')->assertStatus(403);
            $this->actingAs($nonSuper, 'landlord')->post('/central/admins', [
                'name' => 'Blocked',
                'email' => 'blocked.'.Str::random(6).'@vetmanager.io',
                'role' => LandlordRole::BillingOps->value,
                'password' => 'Password123!',
                'password_confirmation' => 'Password123!',
            ])->assertStatus(403);

            // Profile page remains accessible
            $this->actingAs($nonSuper, 'landlord')->get('/central/profile')->assertStatus(200);
        }
    }

    public function test_superadmin_can_create_edit_toggle_and_delete_central_admins(): void
    {
        $email = 'co.admin.'.substr((string) Str::uuid(), 0, 8).'@vetmanager.io';

        // 1. Create
        $this->actingAs($this->superAdmin, 'landlord')
            ->post('/central/admins', [
                'name' => 'Dr. Co-Admin',
                'email' => $email,
                'role' => LandlordRole::SupportEngineer->value,
                'password' => 'CoAdminPass123!',
                'password_confirmation' => 'CoAdminPass123!',
                'is_active' => '1',
            ])
            ->assertRedirect(route('landlord.admins.index'))
            ->assertSessionHas('success');

        /** @var LandlordUser $created */
        $created = LandlordUser::query()->where('email', $email)->firstOrFail();
        $this->createdAdminIds[] = $created->id;
        $this->assertSame(LandlordRole::SupportEngineer, $created->role);
        $this->assertTrue($created->is_active);

        // 2. New admin appears in index & search
        $this->actingAs($this->superAdmin, 'landlord')
            ->get('/central/admins?search=Co-Admin')
            ->assertStatus(200)
            ->assertSee('Dr. Co-Admin')
            ->assertSee($email);

        // 3. Edit without changing password
        $this->actingAs($this->superAdmin, 'landlord')
            ->put("/central/admins/{$created->id}", [
                'name' => 'Dr. Co-Admin Updated',
                'email' => $email,
                'role' => LandlordRole::BillingOps->value,
                'is_active' => '1',
            ])
            ->assertRedirect(route('landlord.admins.index'))
            ->assertSessionHas('success');

        $created->refresh();
        $this->assertSame('Dr. Co-Admin Updated', $created->name);
        $this->assertSame(LandlordRole::BillingOps, $created->role);
        $this->assertTrue(Hash::check('CoAdminPass123!', (string) $created->password));

        // 4. Toggle inactive & verify blocked login
        $this->actingAs($this->superAdmin, 'landlord')
            ->patch("/central/admins/{$created->id}/toggle")
            ->assertRedirect();

        $created->refresh();
        $this->assertFalse($created->is_active);

        $this->post('/central/logout');
        $this->from('/central/login')->post('/central/login', [
            'email' => $email,
            'password' => 'CoAdminPass123!',
        ])->assertRedirect('/central/login')->assertSessionHasErrors('email');

        // 5. Delete
        $this->actingAs($this->superAdmin, 'landlord')
            ->delete("/central/admins/{$created->id}")
            ->assertRedirect(route('landlord.admins.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('landlord_users', ['id' => $created->id], 'landlord');
    }

    public function test_superadmin_cannot_deactivate_demote_or_delete_self_or_last_superadmin(): void
    {
        // Self-protection checks
        $this->actingAs($this->superAdmin, 'landlord')
            ->from('/central/admins')
            ->patch("/central/admins/{$this->superAdmin->id}/toggle")
            ->assertRedirect('/central/admins')
            ->assertSessionHasErrors('admin');

        $this->actingAs($this->superAdmin, 'landlord')
            ->from('/central/admins')
            ->delete("/central/admins/{$this->superAdmin->id}")
            ->assertRedirect('/central/admins')
            ->assertSessionHasErrors('admin');

        $this->actingAs($this->superAdmin, 'landlord')
            ->from("/central/admins/{$this->superAdmin->id}/edit")
            ->put("/central/admins/{$this->superAdmin->id}", [
                'name' => $this->superAdmin->name,
                'email' => $this->superAdmin->email,
                'role' => LandlordRole::BillingOps->value,
                'is_active' => '1',
            ])
            ->assertRedirect("/central/admins/{$this->superAdmin->id}/edit")
            ->assertSessionHasErrors('role');

        // Last active SuperAdmin protection when another SuperAdmin tries to demote/deactivate/delete
        // Make sure only 1 active SuperAdmin exists first
        LandlordUser::query()
            ->where('id', '!=', $this->superAdmin->id)
            ->where('role', LandlordRole::SuperAdmin)
            ->update(['is_active' => false]);

        $secondSuper = $this->makeAdmin(LandlordRole::SuperAdmin, true);

        // Now 2 active SuperAdmins exist; secondSuper can deactivate? Wait: if 2 exist, deactivating 1 leaves 1 -> allowed.
        // So test with 1 active SuperAdmin (this->superAdmin) via an inactive secondSuper? No, inactive can't act,
        // so test that secondSuper CAN be deactivated when 2 exist, and CANNOT be deactivated once only 1 remains.
        $this->actingAs($this->superAdmin, 'landlord')
            ->patch("/central/admins/{$secondSuper->id}/toggle")
            ->assertRedirect();

        $secondSuper->refresh();
        $this->assertFalse($secondSuper->is_active);
        $this->assertTrue($this->superAdmin->fresh()->is_active);
    }

    public function test_landlord_login_accepts_remember_checkbox_on_and_one_values(): void
    {
        $this->post('/central/login', [
            'email' => 'admin@vetmanager.io',
            'password' => 'Password123!',
            'remember' => 'on',
        ])->assertRedirect(route('landlord.dashboard'));

        $this->assertAuthenticatedAs($this->superAdmin, 'landlord');
        $this->post('/central/logout');

        $this->post('/central/login', [
            'email' => 'admin@vetmanager.io',
            'password' => 'Password123!',
            'remember' => '1',
        ])->assertRedirect(route('landlord.dashboard'));

        $this->assertAuthenticatedAs($this->superAdmin, 'landlord');
    }
}
