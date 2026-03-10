# Gestione Dati Aziendali

Sistema completo per la gestione dei dati aziendali con supporto multi-indirizzo per PDF e fatturazione elettronica.

## Struttura Database

### Tabella `company_settings`
Contiene i dati principali dell'azienda:
- Dati anagrafici (ragione sociale, P.IVA, C.F., forma giuridica)
- Contatti (telefono, email, PEC, sito web)
- Dati per fatturazione elettronica (codice SDI, REA, capitale sociale, regime fiscale)
- Dati bancari (IBAN, SWIFT/BIC)
- Impostazioni PDF (footer fatture/preventivi, termini di pagamento)

### Tabella `company_addresses`
Gestisce gli indirizzi multipli dell'azienda:
- **Tipi supportati:**
  - `legal`: Sede legale
  - `operational`: Sede operativa
  - `warehouse`: Magazzino
  - `administrative`: Sede amministrativa
  - `billing`: Indirizzo di fatturazione
  - `shipping`: Indirizzo di spedizione
  - `other`: Altro

## Utilizzo

### Nel Controller

```php
use App\Services\CompanyService;

class YourController extends Controller
{
    protected $companyService;

    public function __construct(CompanyService $companyService)
    {
        $this->companyService = $companyService;
    }

    public function index()
    {
        // Ottieni l'azienda attiva
        $company = $this->companyService->getActiveCompany();
        
        // Ottieni l'indirizzo legale
        $legalAddress = $this->companyService->getLegalAddress();
        
        // Ottieni tutti gli indirizzi
        $addresses = $this->companyService->getAllAddresses();
        
        // Ottieni indirizzi per tipo
        $warehouses = $this->companyService->getAddressesByType('warehouse');
    }
}
```

### Per PDF

```php
// Ottieni dati formattati per l'intestazione PDF
$companyData = $this->companyService->getCompanyDataForPdf();

// Output:
// [
//     'name' => 'GestioLab SRL',
//     'address' => 'Via Roma, 123\n20121 Milano (MI)',
//     'phone' => '+39 02 1234567',
//     'email' => 'info@gestiolab.it',
//     'website' => 'https://www.gestiolab.it',
//     'vat_number' => 'IT12345678901',
//     'tax_code' => '12345678901',
//     'tax_info' => 'P.IVA: IT12345678901 - C.F.: 12345678901',
//     'rea_info' => 'REA MI n. 123456',
//     'share_capital' => 10000.00,
//     'logo_path' => null
// ]

// Footer per fatture
$invoiceFooter = $this->companyService->getInvoiceFooter();

// Footer per preventivi
$quoteFooter = $this->companyService->getQuoteFooter();

// Termini di pagamento
$paymentTerms = $this->companyService->getPaymentTerms();
```

### Per Fatturazione Elettronica

```php
// Ottieni dati formattati per FatturaPA
$einvoiceData = $this->companyService->getCompanyDataForElectronicInvoice();

// Output conforme allo standard FatturaPA:
// [
//     'denominazione' => 'GestioLab',
//     'indirizzo' => 'Via Roma, 123',
//     'cap' => '20121',
//     'comune' => 'Milano',
//     'provincia' => 'MI',
//     'nazione' => 'IT',
//     'id_fiscale_iva' => [
//         'id_paese' => 'IT',
//         'id_codice' => '12345678901'
//     ],
//     'codice_fiscale' => '12345678901',
//     'regime_fiscale' => 'RF01',
//     'codice_destinatario' => 'ABCDEFG',
//     'pec_destinatario' => 'gestiolab@pec.it',
//     ...
// ]
```

### Gestione Indirizzi

```php
// Creare un nuovo indirizzo
$address = $this->companyService->saveAddress([
    'type' => 'warehouse',
    'label' => 'Magazzino Roma',
    'address' => 'Via dei Magazzini, 45',
    'city' => 'Roma',
    'province' => 'RM',
    'postal_code' => '00100',
    'country' => 'IT',
    'is_default' => false,
    'is_active' => true,
]);

// Aggiornare un indirizzo esistente
$address = $this->companyService->saveAddress($data, $addressId);

// Eliminare un indirizzo
$this->companyService->deleteAddress($addressId);

// Impostare come predefinito
$address->setAsDefault();
```

### Nel Model

```php
// Ottenere attributi formattati
$company = CompanySetting::first();

echo $company->full_name;      // "GestioLab SRL"
echo $company->tax_info;       // "P.IVA: IT12345678901 - C.F.: 12345678901"
echo $company->rea_info;       // "REA MI n. 123456"

// Relazioni
$addresses = $company->addresses;
$legalAddress = $company->legalAddress();
$defaultAddress = $company->defaultAddress();
$warehouses = $company->addressesByType('warehouse');

// Indirizzo
$address = CompanyAddress::first();
echo $address->full_address;         // Indirizzo multi-riga
echo $address->single_line_address;  // Indirizzo su una riga
echo $address->type_label;           // "Sede Legale"
echo $address->display_name;         // "Sede Legale" o label custom
```

## Routes Disponibili

```php
// Visualizza dati aziendali
GET  /company

// Modifica dati aziendali
GET  /company/edit
PUT  /company

// Gestione indirizzi
GET    /company/addresses/create
POST   /company/addresses
GET    /company/addresses/{address}/edit
PUT    /company/addresses/{address}
DELETE /company/addresses/{address}
POST   /company/addresses/{address}/default
```

## Seeder

Per popolare i dati di esempio:

```bash
php artisan db:seed --class=CompanySettingSeeder
```

## Factory

Per creare dati di test:

```php
// Crea un'azienda con indirizzi
$company = CompanySetting::factory()
    ->has(CompanyAddress::factory()->count(3))
    ->create();

// Crea un indirizzo specifico
$legalAddress = CompanyAddress::factory()->legal()->create();
$warehouse = CompanyAddress::factory()->warehouse()->create();
$operational = CompanyAddress::factory()->operational()->default()->create();
```

## Cache

I dati aziendali sono cached per 1 ora per migliorare le performance. Il cache viene automaticamente invalidato quando si aggiornano i dati.

```php
// Pulire manualmente la cache
$this->companyService->clearCache();
```

## Note Importanti

1. Solo un'azienda può essere attiva alla volta (`is_active = true`)
2. Ogni azienda può avere più indirizzi di diversi tipi
3. Solo un indirizzo può essere predefinito per azienda
4. Il codice SDI deve essere di 7 caratteri
5. Il regime fiscale segue i codici standard (RF01, RF02, RF19, etc.)
6. I dati sono ottimizzati sia per PDF che per XML FatturaPA

## Numerazione Documenti Annuale (.env)

La numerazione iniziale dei documenti è configurabile tramite variabili ambiente:

```dotenv
DOCNUM_START_YEAR=2026
DOCNUM_INVOICE_START=50
DOCNUM_CREDIT_NOTE_START=1
DOCNUM_DDT_START=1
DOCNUM_QUOTE_START=1
DOCNUM_ORDER_START=1
```

Comportamento:
- il valore `DOCNUM_*_START` si applica solo se l'anno del documento coincide con `DOCNUM_START_YEAR`
- per anni diversi, la base torna automaticamente a `1`
- il sistema assegna sempre il primo progressivo libero disponibile

Se la configurazione è in cache, dopo la modifica eseguire:

```bash
php artisan config:clear
```

## Regimi Fiscali Standard

- **RF01**: Regime ordinario
- **RF02**: Regime dei contribuenti minimi
- **RF19**: Regime forfettario
- Altri codici disponibili secondo normativa italiana
