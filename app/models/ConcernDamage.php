<?php
namespace App\Models;
use App\Core\Model;

class ConcernDamage extends Model {
    protected string $table = 'damages';
    protected bool $tenantScoped = true;
}
