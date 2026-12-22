<?php

namespace App\Modules\Reporting\Models;

use Illuminate\Database\Eloquent\Model;

class FinanceEntry extends Model
{
    public const UPDATED_AT = null;

    protected $hidden = ['photo', 'fingerprint'];
}
