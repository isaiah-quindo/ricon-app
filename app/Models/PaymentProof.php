<?php

namespace App\Models;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class PaymentProof extends Model
{
    use HasUuids;

    protected $fillable = [
        'registration_id',
        'image_path',
        'payment_method',
        'status',
        'admin_notes',
        'verified_at',
    ];

    protected $casts = [
        'verified_at' => 'datetime',
    ];

    public function registration()
    {
        return $this->belongsTo(Registration::class);
    }

    /**
     * Saves an uploaded receipt and returns its path. Storage can fail by returning false instead of
     * throwing, so stop here: otherwise the entry or order would go through without its receipt.
     */
    public static function storeFile(UploadedFile $file, string $folder): string
    {
        return rescue(fn () => $file->store($folder, 's3')) ?: throw ValidationException::withMessages([
            'proof_of_payment' => "We couldn't save your proof of payment, so nothing was submitted. You don't need to pay again. Choose the file and try again.",
        ]);
    }
}
