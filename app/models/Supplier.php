<?php
namespace App\Models;
use App\Core\Model;
use App\Core\Auth;

class Supplier extends Model {
    protected string $table = 'suppliers';
    protected bool $tenantScoped = false;

    public function insert(array $data): int {
        if (($cid = Auth::concernId()) !== null) {
            $data['concern_id'] = $cid;
        }

        return parent::insert($data);
    }
}
