<?php

namespace App\Modules\Identity;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tenant_id
 * @property int $user_id
 * @property string $role
 * @property bool $active
 * @property string|null $phone
 * @property string|null $display_name
 * @property string|null $profile_photo_path
 * @property Carbon|null $dashboard_hidden_at
 */
class Membership extends Model
{
    protected $guarded = [];

    protected $hidden = ['profile_photo_path'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'dashboard_hidden_at' => 'datetime'];
    }
}
