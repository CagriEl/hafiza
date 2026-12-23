<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Schema;

class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_MUDURLUK = 'Müdürlük';

    public const ROLE_ANALIZ_EKIBI = 'Analiz Ekibi';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'sorumlu_ad_soyad', // Eklendi
        'sorumlu_unvan',    // Eklendi
        'sorumlu_dahili',
        'vice_mayor_id',
        'vekalet_baslangic',
        'vekalet_bitis',
        'vekalet_tam_yetki',
        'vekalet_mudurluk_user_id',
        'directorate_id',
        'role',
        'is_active',
        'include_in_performance_charts',
        'can_manage_rapor_haftalari',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'vekalet_baslangic' => 'date',
            'vekalet_bitis' => 'date',
            'vekalet_tam_yetki' => 'boolean',
            'include_in_performance_charts' => 'boolean',
            'can_manage_rapor_haftalari' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isActiveAccount();
    }

    /**
     * Eski kayıtlarda veya test şemalarında kolon yoksa hesap aktif kabul edilir.
     */
    public function isActiveAccount(): bool
    {
        if (! array_key_exists('is_active', $this->getAttributes())) {
            return true;
        }

        $value = $this->getAttributes()['is_active'];
        if ($value === null) {
            return true;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeActiveAccount(Builder $query): Builder
    {
        $table = $query->getModel()->getTable();
        if (! Schema::hasColumn($table, 'is_active')) {
            return $query;
        }

        $column = $query->qualifyColumn('is_active');

        return $query->where(function (Builder $inner) use ($column): void {
            $inner->where($column, true)->orWhereNull($column);
        });
    }

    public function viceMayor(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(ViceMayor::class);
    }

    public function directorate(): BelongsTo
    {
        return $this->belongsTo(Directorate::class);
    }

    public function vekaletMudurlukUser(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'vekalet_mudurluk_user_id');
    }

    public function assignedDirectorates(): BelongsToMany
    {
        return $this->belongsToMany(
            User::class,
            'control_team_user_directorate',
            'user_id',
            'directorate_id'
        );
    }

    /**
     * Rapor ve müdürlük seçicilerinde listelenecek hesaplar: yalnızca müdürlük rolü;
     * sistem yöneticisi, başkan yardımcılığı ve denetim ekibi hariç.
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeOnlyMudurlukReportingAccounts(Builder $query): Builder
    {
        $viceIds = ViceMayor::query()->pluck('user_id');
        $roleColumn = $query->qualifyColumn('role');

        $query
            ->whereKeyNot(1)
            ->whereIn($roleColumn, [
                self::ROLE_MUDURLUK,
                'mudurluk',
                'MUDURLUK',
                'Mudurluk',
                'müdürlük',
                'MÜDÜRLÜK',
            ])
            // Gelirler Müdürlüğü rapor setinden çıkarılır (talimat).
            ->where(function (Builder $q): void {
                $q->whereDoesntHave('directorate', fn (Builder $d) => $d->where('code', 'GM'))
                    ->orWhereDoesntHave('directorate');
            });

        if ($viceIds->isNotEmpty()) {
            $query->whereNotIn($query->qualifyColumn('id'), $viceIds->all());
        }

        return $query;
    }

    /**
     * @return Builder<User>
     */
    public static function queryMudurlukReportingAccounts(): Builder
    {
        return static::query()->onlyMudurlukReportingAccounts()->orderBy('name');
    }

    /**
     * Performans / iş yükü grafiklerinde y ekseninde gösterilecek müdürlük hesapları.
     *
     * @return Builder<User>
     */
    public static function queryPerformanceChartDirectorates(): Builder
    {
        $q = static::query()->onlyMudurlukReportingAccounts();
        $includeColumn = $q->qualifyColumn('include_in_performance_charts');

        return $q
            ->where(function (Builder $query) use ($includeColumn): void {
                // Eski kayitlarda NULL gelebilecegi icin NULL'u da "dahil" kabul ediyoruz.
                $query
                    ->where($includeColumn, true)
                    ->orWhereNull($includeColumn);
            })
            ->orderBy($q->qualifyColumn('name'));
    }

    /**
     * Sistem yöneticisi (id=1): tüm müdürlük verilerine erişim.
     */
    public function isReportingSuperAdmin(): bool
    {
        return (int) $this->id === 1;
    }

    /**
     * Raporlarda görülebilecek müdürlük kullanıcı id listesi.
     * null = kısıtlama yok (yalnızca süper admin).
     *
     * @return list<int>|null
     */
    public function reportAudienceUserIds(): ?array
    {
        if ($this->isReportingSuperAdmin()) {
            return null;
        }

        $viceMayorKayit = ViceMayor::query()->where('user_id', $this->id)->first();
        if ($viceMayorKayit) {
            return self::query()
                ->where('vice_mayor_id', $viceMayorKayit->id)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();
        }

        $ids = [(int) $this->id];
        if ($this->hasActiveVekaletFullAuthority()) {
            $mudurlukId = (int) $this->vekalet_mudurluk_user_id;
            if ($mudurlukId > 0) {
                $ids[] = $mudurlukId;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * 7+ gün vekalette tam yetki: süre kuralı sağlanmıyorsa ek rapor erişimi verilmez (veri silinmez).
     */
    public function hasActiveVekaletFullAuthority(): bool
    {
        if (! $this->vekalet_tam_yetki) {
            return false;
        }
        if (! $this->vekalet_baslangic || ! $this->vekalet_bitis || ! $this->vekalet_mudurluk_user_id) {
            return false;
        }

        $days = $this->vekaletInclusiveCalendarDays();
        if ($days === null || $days < 7) {
            return false;
        }

        $start = \Carbon\Carbon::parse($this->vekalet_baslangic)->startOfDay();
        $end = \Carbon\Carbon::parse($this->vekalet_bitis)->endOfDay();

        return now()->between($start, $end);
    }

    public function vekaletInclusiveCalendarDays(): ?int
    {
        if (! $this->vekalet_baslangic || ! $this->vekalet_bitis) {
            return null;
        }
        $a = \Carbon\Carbon::parse($this->vekalet_baslangic)->startOfDay();
        $b = \Carbon\Carbon::parse($this->vekalet_bitis)->startOfDay();

        return (int) $a->diffInDays($b) + 1;
    }

    public function canViewReportDataForOwnerId(int $ownerUserId): bool
    {
        $audience = $this->reportAudienceUserIds();
        if ($audience === null) {
            return true;
        }

        return in_array($ownerUserId, $audience, true);
    }

    /**
     * Başkan yardımcılığı hesabı (ViceMayor kaydı).
     */
    public function isViceMayorAccount(): bool
    {
        return ViceMayor::query()->where('user_id', $this->id)->exists();
    }

    /**
     * Rapor oluşturan müdürlük hesabı: süper admin ve başkan yardımcısı değil.
     */
    public function isMudurlukReportingAccount(): bool
    {
        if ($this->isReportingSuperAdmin()) {
            return false;
        }

        if ($this->isViceMayorAccount()) {
            return false;
        }

        $role = trim((string) $this->role);
        $isMudurlukRole = in_array($role, [
            self::ROLE_MUDURLUK,
            'mudurluk',
            'MUDURLUK',
            'Mudurluk',
            'müdürlük',
            'MÜDÜRLÜK',
        ], true);

        if (! $isMudurlukRole) {
            return false;
        }

        return true;
    }

    public function isMaliHizmetlerAccount(): bool
    {
        if ($this->directorate?->code === 'MHM') {
            return true;
        }

        $name = mb_strtolower(trim((string) ($this->name ?? '')));

        return str_contains($name, 'mali hizmetler');
    }

    public function isDestekHizmetleriAccount(): bool
    {
        $name = mb_strtolower(trim((string) ($this->name ?? '')));

        return str_contains($name, 'destek hizmetleri');
    }

    public function isControlTeam(): bool
    {
        return trim((string) $this->role) === self::ROLE_ANALIZ_EKIBI
            && $this->isActiveAccount();
    }

    public function canManageRaporHaftalari(): bool
    {
        if ($this->isReportingSuperAdmin()) {
            return true;
        }

        return $this->isControlTeam() && (bool) $this->can_manage_rapor_haftalari;
    }
}
