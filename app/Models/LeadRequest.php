<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LeadRequest extends Model
{
    use HasFactory;

    public const STATUS_NEW = 'new';
    public const STATUS_REVIEWED = 'reviewed';
    public const STATUS_CLOSED = 'closed';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'uuid',
        'service_type',
        'estimated_amount',
        'contact_value',
        'comment',
        'attachment_disk',
        'attachment_path',
        'attachment_original_name',
        'attachment_mime',
        'attachment_size',
        'source_page',
        'status',
        'meta',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'meta' => 'array',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function serviceOptions(): array
    {
        return [
            'mfo_overpayment' => 'Возврат переплаты по МФО',
            'credit_insurance' => 'Возврат страховки по кредиту',
            'mortgage_insurance' => 'Возврат страховки по ипотеке',
            'document_review' => 'Нужно проверить договор и понять перспективу',
        ];
    }

    public function serviceLabel(): string
    {
        return self::serviceOptions()[$this->service_type] ?? $this->service_type;
    }

    public function hasAttachment(): bool
    {
        return is_string($this->attachment_path) && $this->attachment_path !== '';
    }
}
