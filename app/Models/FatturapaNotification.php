<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Builder;

use App\Models\ReceivedInvoice;
use App\Models\CreditNote;

class FatturapaNotification extends Model
{
    use HasFactory, BelongsToTenant;

    protected $table = 'fatturapa_notifications';

    protected $hidden = ['notification_data'];

    protected $fillable = [
        'tenant_id',
        'invoice_id',
        'credit_note_id',
        'received_invoice_id',
        'parent_notification_id',
        'notification_type',
        'fatturapa_notification_id',
        'status',
        'notification_data',
        'description',
        'file_name',
        'file_path',
        'received_at',
        'processed_at',
    ];

    protected $casts = [
        'notification_data' => 'array',
        'received_at' => 'datetime',
        'processed_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Relazione con Invoice
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * Relazione con CreditNote (ciclo attivo)
     */
    public function creditNote(): BelongsTo
    {
        return $this->belongsTo(CreditNote::class);
    }

    /**
     * Relazione con ReceivedInvoice (passivo)
     */
    public function receivedInvoice(): BelongsTo
    {
        return $this->belongsTo(ReceivedInvoice::class);
    }

    /**
     * Notifica "padre" (es. Acquisto/Ricezione) a cui questa notifica è collegata come dettaglio.
     */
    public function parentNotification(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_notification_id');
    }

    /**
     * Notifiche di dettaglio collegate (es. Acquisto/MetaDati).
     */
    public function detailNotifications(): HasMany
    {
        return $this->hasMany(self::class, 'parent_notification_id');
    }

    /**
     * Shortcut: MetaDati collegati alla notifica Acquisto/Ricezione.
     */
    public function purchaseMetadata(): HasOne
    {
        return $this->hasOne(self::class, 'parent_notification_id')
            ->where(function ($q) {
                // Pool can emit both MetaDati and Metadati labels; also fallback to type/RowKey patterns.
                $q->where('notification_data->Tipo', 'MetaDati')
                    ->orWhere('notification_data->Tipo', 'Metadati')
                    ->orWhere('notification_type', 'Metadati')
                    ->orWhere('fatturapa_notification_id', 'like', '%_MT_%');
            });
    }

    /**
     * Scope per notifiche non processate
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeVisibleToBusiness(Builder $query): Builder
    {
        return $query->where(function (Builder $query): void {
            $query->whereNotNull('fatturapa_notifications.invoice_id')
                ->orWhereNotNull('fatturapa_notifications.credit_note_id')
                ->orWhereRaw(self::purchaseDirectionSql());
        });
    }

    public function scopePlatformReview(Builder $query): Builder
    {
        return $query->whereNull('fatturapa_notifications.invoice_id')
            ->whereNull('fatturapa_notifications.credit_note_id')
            ->whereRaw('NOT ('.self::purchaseDirectionSql().')');
    }

    public function scopePurchaseDirection(Builder $query): Builder
    {
        return $query->whereRaw(self::purchaseDirectionSql());
    }

    private static function purchaseDirectionSql(): string
    {
        $data = 'fatturapa_notifications.notification_data';
        $italian = "JSON_EXTRACT($data, '$.Direzione')";
        $english = "JSON_EXTRACT($data, '$.Direction')";
        $normalize = fn (string $value) => "CASE WHEN JSON_TYPE($value) = 'NULL' OR $value IS NULL THEN NULL WHEN JSON_TYPE($value) = 'STRING' THEN JSON_UNQUOTE($value) ELSE '' END";
        $trimChars = 'CONVERT(CHAR(0, 9, 10, 11, 13, 32) USING utf8mb4)';
        $trimPattern = "CONCAT('^[', $trimChars, ']+|[', $trimChars, ']+$')";
        $direction = "BINARY LOWER(REGEXP_REPLACE(COALESCE(".$normalize($italian).', '.$normalize($english).", ''), $trimPattern, ''))";
        $rowKey = "COALESCE(JSON_UNQUOTE(JSON_EXTRACT($data, '$.RowKey')), '')";

        return "($direction IN ('acquisto', 'ricezione', 'passivo', 'a') OR "
            ."($direction NOT IN ('acquisto', 'ricezione', 'passivo', 'a', 'vendita', 'invio', 'attivo', 'v') "
            ."AND COALESCE(JSON_TYPE(JSON_EXTRACT($data, '$.RowKey')), '') = 'STRING' "
            ."AND LEFT($rowKey, 14) REGEXP '^[0-9]{14}$' AND BINARY SUBSTRING($rowKey, 15, 3) = '-A-'))";
    }

    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        return parent::resolveRouteBindingQuery($query, $value, $field)->visibleToBusiness();
    }

    /**
     * Scope per tipo di notifica
     */
    public function scopeByType($query, string $type)
    {
        return $query->where('notification_type', $type);
    }

    /**
     * Marca la notifica come processata
     */
    public function markAsProcessed(): self
    {
        $this->update([
            'status' => 'processed',
            'processed_at' => now(),
        ]);

        return $this;
    }

    /**
     * Marca la notifica come fallita
     */
    public function markAsFailed(): self
    {
        $this->update(['status' => 'failed']);
        return $this;
    }
}
