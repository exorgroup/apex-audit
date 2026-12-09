<?php

namespace Apex\Audit\Tests\Fixtures;

use Apex\Audit\Traits\ApexAuditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Invoice extends Model
{
    use ApexAuditable;
    use SoftDeletes;

    protected $fillable = ['number', 'total'];
}
