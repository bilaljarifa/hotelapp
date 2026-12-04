<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

class User extends Authenticatable
{
    public const DEMO_EMAILS = ['reception@example.test', 'manager@example.test'];

    public function staffProfile(): array
    {
        $profile = $this->only(['id', 'name', 'email']);
        if ($this->hotel_id && $this->role_id) {
            $role = DB::table('roles')->where('id', $this->role_id)->value('code');
            if (in_array($role, ['hotel_manager', 'receptionist', 'housekeeping'], true)) {
                $profile['role'] = $role;
            }
        }
        if (($profile['role'] ?? null) === 'housekeeping') {
            $profile['workspace'] = 'housekeeping';
        }
        return $profile;
    }

    public function managementHotelId(): int
    {
        return $this->hotelForRoles(['hotel_manager']);
    }

    public function receptionHotelId(): int
    {
        return $this->hotelForRoles(['hotel_manager', 'receptionist']);
    }

    public function roomOperationsHotelId(): int
    {
        return $this->hotelForRoles(['hotel_manager', 'receptionist', 'housekeeping']);
    }

    private function hotelForRoles(array $roles): int
    {
        $allowed = $this->hotel_id && DB::table('roles')->where('id', $this->role_id)->whereIn('code', $roles)->exists();
        abort_unless($allowed, 403, 'This account cannot access this hotel operation.');

        return $this->hotel_id;
    }

    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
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
        ];
    }
}
