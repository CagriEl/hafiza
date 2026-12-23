<?php

namespace Tests\Unit;

use App\Models\User;
use App\Support\AnalizEkibiKoordinasyonPlan;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AnalizEkibiPassiveModeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('control_team_user_directorate');
        Schema::dropIfExists('users');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('password')->nullable();
            $table->string('role')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('can_manage_rapor_haftalari')->default(false);
            $table->timestamps();
        });

        Schema::create('control_team_user_directorate', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('directorate_id');
        });
    }

    public function test_passive_analiz_member_is_not_control_team_and_cannot_manage_weeks(): void
    {
        User::query()->create([
            'name' => 'Sistem',
            'email' => 'sistem@example.com',
            'password' => 'x',
            'role' => null,
            'is_active' => true,
        ]);

        $user = User::query()->create([
            'name' => 'Ayrılan Üye',
            'email' => 'pasif@example.com',
            'password' => 'x',
            'role' => User::ROLE_ANALIZ_EKIBI,
            'is_active' => false,
            'can_manage_rapor_haftalari' => true,
        ]);
        $this->assertFalse($user->isActiveAccount());
        $this->assertFalse($user->isControlTeam());
        $this->assertFalse($user->canManageRaporHaftalari());
    }

    public function test_active_analiz_member_stays_on_team(): void
    {
        $user = User::query()->create([
            'name' => 'Aktif Üye',
            'email' => 'aktif@example.com',
            'password' => 'x',
            'role' => User::ROLE_ANALIZ_EKIBI,
            'is_active' => true,
            'can_manage_rapor_haftalari' => true,
        ]);

        $this->assertTrue($user->isActiveAccount());
        $this->assertTrue($user->isControlTeam());
        $this->assertTrue($user->canManageRaporHaftalari());
    }

    public function test_portfolio_hides_passive_members(): void
    {
        $aktif = User::query()->create([
            'name' => 'Aktif Analiz',
            'email' => 'aktif-port@example.com',
            'password' => 'x',
            'role' => User::ROLE_ANALIZ_EKIBI,
            'is_active' => true,
        ]);
        User::query()->create([
            'name' => 'Pasif Analiz',
            'email' => 'pasif-port@example.com',
            'password' => 'x',
            'role' => User::ROLE_ANALIZ_EKIBI,
            'is_active' => false,
        ]);

        $ids = collect(AnalizEkibiKoordinasyonPlan::portfolio())->pluck('id')->all();

        $this->assertSame([(int) $aktif->id], $ids);
    }
}
