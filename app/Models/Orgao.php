<?php

namespace App\Models;

use Database\Factories\OrgaoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Orgao extends Model
{
    /** @use HasFactory<OrgaoFactory> */
    use HasFactory;

    protected $table = 'orgaos';

    protected $fillable = ['name'];

    public function despesas(): HasMany
    {
        return $this->hasMany(Despesa::class);
    }
}
