<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Per-tenant branding: logo, the two brand colours and the label. The label is
 * what the shell prints under the wordmark, so these four columns govern the
 * chrome of every screen.
 *
 * Phase 1 reads it only; editing arrives with the white-label plan.
 */
class Style extends Model
{
    protected $table = 'styles';

    protected $guarded = [];
}
