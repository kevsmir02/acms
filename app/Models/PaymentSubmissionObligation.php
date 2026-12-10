<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentSubmissionObligation extends Model
{
    protected $table = 'payment_submission_obligations';

    protected $fillable = [
        'payment_submission_id',
        'obligation_id',
    ];

    /** @return BelongsTo<PaymentSubmission, $this> */
    public function paymentSubmission(): BelongsTo
    {
        return $this->belongsTo(PaymentSubmission::class, 'payment_submission_id');
    }

    /** @return BelongsTo<Obligation, $this> */
    public function obligation(): BelongsTo
    {
        return $this->belongsTo(Obligation::class, 'obligation_id');
    }
}
