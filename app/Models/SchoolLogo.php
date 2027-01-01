<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Logo sekolah (base64). Tampil di halaman publik, jadi tidak dibatasi konteks tenant. */
#[Fillable(['school_id', 'mime', 'data'])]
class SchoolLogo extends Model
{
    protected $primaryKey = 'school_id';

    public $incrementing = false;
}
