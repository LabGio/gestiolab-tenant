<?php

namespace App\Models;

use App\Services\TenantContext;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class TenantFatturapaSettings extends Model
{
    public const DEFAULTS = [
        'polling_enabled' => true,
        'polling_interval' => 300,
        'polling_timezone' => 'Europe/Rome',
        'passive_enabled' => true,
        'passive_auto_download' => true,
        'passive_auto_process' => false,
        'passive_archive_days' => 90,
        'notifications_enabled' => false,
        'notification_email' => null,
        'paal_cache_enabled' => true,
        'paal_cache_max_stale' => 3600,
        'product_match_threshold' => 80,
        'product_match_cache_ttl' => 300,
        'xml_versione' => 'FPR12',
        'xml_progressivo_invio' => '00001',
        'xml_codice_destinatario' => '0000000',
        'xml_natura_zero' => 'N2.2',
        'xml_sistema_emittente' => '',
    ];

    public const LABELS = [
        'polling_enabled' => 'Polling attivo',
        'polling_interval' => 'Intervallo polling (secondi, multiplo di 60)',
        'polling_timezone' => 'Fuso orario polling',
        'passive_enabled' => 'Fatture passive attive',
        'passive_auto_download' => 'Download automatico passive',
        'passive_auto_process' => 'Elaborazione automatica passive (non pianificata: lavorazione manuale)',
        'passive_archive_days' => 'Archiviazione passive dopo (giorni; 0 disattiva)',
        'notifications_enabled' => 'Notifiche email attive',
        'notification_email' => 'Email notifiche',
        'paal_cache_enabled' => 'Cache PAAL attiva',
        'paal_cache_max_stale' => 'Durata cache PAAL (secondi)',
        'product_match_threshold' => 'Soglia abbinamento prodotti (%)',
        'product_match_cache_ttl' => 'Durata cache abbinamento (secondi)',
        'xml_versione' => 'Versione XML',
        'xml_progressivo_invio' => 'Progressivo invio XML',
        'xml_codice_destinatario' => 'Codice destinatario XML predefinito',
        'xml_natura_zero' => 'Natura XML per IVA zero',
        'xml_sistema_emittente' => 'Sistema emittente XML',
    ];

    public const BOOLEANS = [
        'polling_enabled', 'passive_enabled', 'passive_auto_download', 'passive_auto_process',
        'notifications_enabled', 'paal_cache_enabled',
    ];

    protected $table = 'tenant_fatturapa_settings';
    protected $primaryKey = 'tenant_id';
    public $incrementing = false;
    protected $fillable = [
        'polling_enabled', 'polling_interval', 'polling_timezone', 'passive_enabled',
        'passive_auto_download', 'passive_auto_process', 'passive_archive_days',
        'notifications_enabled', 'notification_email', 'paal_cache_enabled', 'paal_cache_max_stale',
        'product_match_threshold', 'product_match_cache_ttl', 'xml_versione', 'xml_progressivo_invio',
        'xml_codice_destinatario', 'xml_natura_zero', 'xml_sistema_emittente',
    ];
    protected $hidden = ['api_key', 'key_version'];
    protected $casts = [
        'api_key' => 'encrypted',
        'polling_enabled' => 'boolean',
        'passive_enabled' => 'boolean',
        'passive_auto_download' => 'boolean',
        'passive_auto_process' => 'boolean',
        'notifications_enabled' => 'boolean',
        'paal_cache_enabled' => 'boolean',
    ];

    public static function rules(): array
    {
        return [
            'polling_enabled' => 'required|boolean',
            'polling_interval' => 'required|integer|min:60|max:4294967295|multiple_of:60',
            'polling_timezone' => 'required|timezone',
            'passive_enabled' => 'required|boolean',
            'passive_auto_download' => 'required|boolean',
            'passive_auto_process' => 'required|boolean',
            'passive_archive_days' => 'required|integer|min:0|max:36500',
            'notifications_enabled' => 'required|boolean',
            'notification_email' => 'nullable|required_if_accepted:notifications_enabled|email|max:255',
            'paal_cache_enabled' => 'required|boolean',
            'paal_cache_max_stale' => 'required|integer|min:0|max:31536000',
            'product_match_threshold' => 'required|numeric|min:0|max:100|decimal:0,2',
            'product_match_cache_ttl' => 'required|integer|min:0|max:31536000',
            'xml_versione' => 'required|in:FPR12,FPA12',
            'xml_progressivo_invio' => 'required|alpha_num|max:10',
            'xml_codice_destinatario' => 'required|alpha_num|min:6|max:7',
            'xml_natura_zero' => 'required|regex:/^N[1-7](?:\.[1-9])?$/',
            'xml_sistema_emittente' => 'nullable|string|max:10',
        ];
    }

    public static function current(): self
    {
        $tenantId = app(TenantContext::class)->current()->getKey();

        return static::query()->find($tenantId)
            ?? throw new LogicException('Impostazioni FatturaPA aziendali non configurate.');
    }
}
