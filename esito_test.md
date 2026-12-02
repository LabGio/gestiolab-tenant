giovanni@laravelubuntu:~/progetti/gestiolab-tenant$ php artisan test --filter=CoreTenantDataIsolationTest

   PASS  Tests\Feature\CoreTenantDataIsolationTest
  ✓ subject and product codes are unique only per tenant                                                                                                                        63.82s  
  ✓ child records are scoped and cross tenant address is rejected                                                                                                                0.13s  

  Tests:    2 passed (10 assertions)
  Duration: 64.03s

giovanni@laravelubuntu:~/progetti/gestiolab-tenant$ php artisan test --filter=CommercialDocumentIsolationTest

   PASS  Tests\Feature\CommercialDocumentIsolationTest
  ✓ order numbers and documents are generated per tenant                                                                                                                        63.84s  
  ✓ document and item cross tenant relations are rejected                                                                                                                        0.15s  

  Tests:    2 passed (10 assertions)
  Duration: 64.07s

giovanni@laravelubuntu:~/progetti/gestiolab-tenant$ php artisan test --filter=CompanySettingTest

   PASS  Tests\Feature\CompanySettingTest
  ✓ can create company with addresses                                                                                                                                           64.54s  
  ✓ can get active company                                                                                                                                                       0.05s  
  ✓ can set default address                                                                                                                                                      0.08s  
  ✓ can get legal address                                                                                                                                                        0.10s  
  ✓ full address attribute                                                                                                                                                       0.08s  
  ✓ company data for pdf                                                                                                                                                         0.08s  
  ✓ company data for electronic invoice                                                                                                                                          0.05s  
  ✓ company service cache                                                                                                                                                        0.07s  
  ✓ company settings and cache are isolated between two tenants                                                                                                                  0.09s  
  ✓ address operations reject an address from another tenant                                                                                                                     0.07s  
  ✓ company lookup requires an explicit tenant context                                                                                                                           0.04s  

  Tests:    11 passed (37 assertions)
  Duration: 65.32s

giovanni@laravelubuntu:~/progetti/gestiolab-tenant$ php artisan test --filter=AccountingContoManagementTest

   PASS  Tests\Feature\AccountingContoManagementTest
  ✓ admin can create a new sottoconto with composed code                                                                                                                        61.88s  
  ✓ store rejects duplicate composed code inside same parent                                                                                                                     0.54s  
  ✓ children endpoint returns only second level accounts for selected mastro                                                                                                     0.79s  

  Tests:    3 passed (14 assertions)
  Duration: 63.30s

giovanni@laravelubuntu:~/progetti/gestiolab-tenant$ php artisan test --filter=WorkOrderWorkflowFeatureTest

   PASS  Tests\Feature\WorkOrderWorkflowFeatureTest
  ✓ admin can close and reopen a signed workorder                                                                                                                               65.16s  
  ✓ closed workorders are read only for admin and worker                                                                                                                         0.11s  
  ✓ admin can view worker hours report filtered by date range                                                                                                                    0.17s  
  ✓ worker can create update and soft delete owned time entry with audit log                                                                                                     0.32s  
  ✓ worker cannot edit or delete another workers time entry                                                                                                                      0.11s  
  ✓ worker can create multiple ddts for an assigned workorder                                                                                                                    0.24s  
  ✓ ticket subscription recalculates minutes on worker update and delete                                                                                                         0.31s  
  ✓ ticket subscription recalculates deferred minutes on worker update and delete                                                                                                0.33s  

  Tests:    8 passed (108 assertions)
  Duration: 66.83s

giovanni@laravelubuntu:~/progetti/gestiolab-tenant$ php artisan test --filter='(PassiveInvoiceProductMatchingTest|PassiveInvoiceNewProductTest)'

   PASS  Tests\Feature\PassiveInvoiceNewProductTest
  ✓ selecting new product creates product and stock movement                                                                                                                    61.35s  

   PASS  Tests\Feature\PassiveInvoiceProductMatchingTest
  ✓ manual selection learns supplier description and code aliases                                                                                                                0.19s  
  ✓ matching uses supplier code alias before description or sku                                                                                                                  0.16s  
  ✓ fuzzy match remains a suggestion and does not create alias                                                                                                                   0.10s  
  ✓ unmatched products review page lists rows and suggestions                                                                                                                    0.14s  
  ✓ resolving unmatched product creates aliases updates line and removes queue entry                                                                                             0.19s  
  ✓ ignoring unmatched product marks row ignored and updates source line                                                                                                         0.13s  
  ✓ backfill command creates supplier code aliases from historical lines                                                                                                         0.12s  
  ✓ statistics page shows matching report and review statuses                                                                                                                    0.17s  

  Tests:    9 passed (58 assertions)
  Duration: 62.67s

giovanni@laravelubuntu:~/progetti/gestiolab-tenant$ php artisan test --filter=ContoTerziServiceTest

   PASS  Tests\Unit\ContoTerziServiceTest
  ✓ get prezzo lavorazione prefers specific processing type then generic                                                                                                        66.93s  
  ✓ registra scarico completes inbound ddt when fully unloaded                                                                                                                   0.19s  
  ✓ prepara riga scarico throws when quantity exceeds availability                                                                                                               0.20s  

  Tests:    3 passed (11 assertions)
  Duration: 67.40s

giovanni@laravelubuntu:~/progetti/gestiolab-tenant$ php artisan test --filter=ProcessingTypeCrudTest

   PASS  Tests\Unit\ProcessingTypeCrudTest
  ✓ can create update and delete processing type                                                                                                                                61.83s  

  Tests:    1 passed (3 assertions)
  Duration: 61.90s

giovanni@laravelubuntu:~/progetti/gestiolab-tenant$ php artisan test --filter=ProcessingTypeHttpTest

   PASS  Tests\Feature\ProcessingTypeHttpTest
  ✓ processing type crud routes work                                                                                                                                            69.67s  

  Tests:    1 passed (10 assertions)
  Duration: 69.75s

giovanni@laravelubuntu:~/progetti/gestiolab-tenant$ php artisan test

   FAIL  Tests\Unit\AccountingServiceReceivedInvoiceStatusTest
  ⨯ sync received invoice archive status archives fully paid invoice                                                                                                            61.87s  
  ⨯ sync received invoice archive status does not archive with open balance                                                                                                      0.02s  

   FAIL  Tests\Unit\AccountingServiceTest
  ⨯ register prima nota from invoice creates balanced double entry                                                                                                               0.13s  
  ⨯ register prima nota from received invoice creates balanced double entry                                                                                                      0.03s  
  ⨯ register prima nota from received invoice keeps double entry even in simplified mode                                                                                         0.05s  
  ⨯ register prima nota from invoice supports split payment                                                                                                                      0.04s  
  ⨯ register prima nota from received invoice supports reverse charge with partial deductibility                                                                                 0.04s  

   FAIL  Tests\Unit\AgendaServiceRecurrenceTest
  ⨯ it creates the next recurring item when completed                                                                                                                            0.05s  
  ⨯ it does not create duplicate recurring items for the same source                                                                                                             0.03s  

   PASS  Tests\Unit\CompanyAddressAttributesTest
  ✓ full address does not include it country                                                                                                                                     0.04s  
  ✓ full address includes non it country                                                                                                                                         0.04s  
  ✓ type label and display name                                                                                                                                                  0.02s  
  ✓ single line address format                                                                                                                                                   0.02s  

   PASS  Tests\Unit\ContoTerziServiceTest
  ✓ get prezzo lavorazione prefers specific processing type then generic                                                                                                         0.10s  
  ✓ registra scarico completes inbound ddt when fully unloaded                                                                                                                   0.22s  
  ✓ prepara riga scarico throws when quantity exceeds availability                                                                                                               0.11s  

   PASS  Tests\Unit\ConvertQuoteToOrderTest
  ✓ it throws if quote is not accepted                                                                                                                                           0.19s  
  ✓ it creates order and converts quote                                                                                                                                          0.24s  
  ✓ it throws if order already exists                                                                                                                                            0.09s  

   PASS  Tests\Unit\ExampleTest
  ✓ that true is true

   PASS  Tests\Unit\OrderItemShippingQuantitiesTest
  ✓ shipped and remaining quantity are calculated from ddt items                                                                                                                 0.16s  
  ✓ remaining quantity never goes below zero                                                                                                                                     0.13s  

   FAIL  Tests\Unit\PassiveInvoiceReopenTest
  ⨯ reopen received invoice reverts inventory and resets classification                                                                                                          0.04s  
  ⨯ reopen received invoice is blocked when stock would go negative                                                                                                              0.03s  
  ⨯ reopen received invoice removes payments and payment entries                                                                                                                 0.03s  

   PASS  Tests\Unit\ProcessingTypeCrudTest
  ✓ can create update and delete processing type                                                                                                                                 0.11s  

   PASS  Tests\Unit\ProductMatchingServiceTest
  ✓ exact alias matching increments confidence and updates last used                                                                                                             0.19s  
  ✓ fuzzy matching above threshold suggests product without creating alias                                                                                                       0.09s  
  ✓ fuzzy matching below threshold records unmatched without suggestion                                                                                                          0.13s  
  ✓ confirm match creates alias and clears unmatched                                                                                                                             0.12s  

   PASS  Tests\Feature\AccountEmailConflictAuditTest
  ✓ audit finds collisions for each pair of account types with data set "utente e operaio"                                                                                       0.09s  
  ✓ audit finds collisions for each pair of account types with data set "utente e agente"                                                                                        0.05s  
  ✓ audit finds collisions for each pair of account types with data set "utente e piattaforma"                                                                                   0.04s  
  ✓ audit finds collisions for each pair of account types with data set "operaio e agente"                                                                                       0.06s  
  ✓ audit finds collisions for each pair of account types with data set "operaio e piattaforma"                                                                                  0.04s  
  ✓ audit finds collisions for each pair of account types with data set "agente e piattaforma"                                                                                   0.08s  
  ✓ audit counts conflicts between all account types without modifying them                                                                                                      0.08s  
  ✓ audit succeeds when emails are distinct                                                                                                                                      0.07s  

   PASS  Tests\Feature\AccountingContoManagementTest
  ✓ admin can create a new sottoconto with composed code                                                                                                                         0.72s  
  ✓ store rejects duplicate composed code inside same parent                                                                                                                     0.59s  
  ✓ children endpoint returns only second level accounts for selected mastro                                                                                                     0.37s  

   PASS  Tests\Feature\AdvanceInvoiceFeatureTest
  ✓ can create advance invoice                                                                                                                                                   0.32s  
  ✓ can create final invoice with advance compensation                                                                                                                           0.23s  
  ✓ residual amount calculation for advance and final                                                                                                                            0.08s  
  ✓ xml generation uses td02 for advance and references advances for final                                                                                                       0.17s  
  ✓ xml generation includes serials as altri dati gestionali                                                                                                                     0.15s  
  ✓ credit note xml generation includes serials as altri dati gestionali                                                                                                         0.14s  
  ✓ validations prevent reusing advance and deleting linked advance                                                                                                              0.09s  

   FAIL  Tests\Feature\AgendaItemPermissionsTest
  ⨯ agent can manage only owned or specifically assigned items                                                                                                                   0.09s  
  ⨯ worker can manage only owned or specifically assigned items                                                                                                                  0.04s  
  ⨯ reminder recipients include admins and specific assignee                                                                                                                     0.09s  
  ✓ agenda dates are converted between display timezone and utc                                                                                                                  0.02s  

   PASS  Tests\Feature\CommercialDocumentIsolationTest
  ✓ order numbers and documents are generated per tenant                                                                                                                         0.18s  
  ✓ document and item cross tenant relations are rejected                                                                                                                        0.11s  

   PASS  Tests\Feature\CompanySettingTest
  ✓ can create company with addresses                                                                                                                                            0.16s  
  ✓ can get active company                                                                                                                                                       0.10s  
  ✓ can set default address                                                                                                                                                      0.08s  
  ✓ can get legal address                                                                                                                                                        0.06s  
  ✓ full address attribute                                                                                                                                                       0.08s  
  ✓ company data for pdf                                                                                                                                                         0.08s  
  ✓ company data for electronic invoice                                                                                                                                          0.05s  
  ✓ company service cache                                                                                                                                                        0.07s  
  ✓ company settings and cache are isolated between two tenants                                                                                                                  0.10s  
  ✓ address operations reject an address from another tenant                                                                                                                     0.08s  
  ✓ company lookup requires an explicit tenant context                                                                                                                           0.06s  

   PASS  Tests\Feature\CoreTenantDataIsolationTest
  ✓ subject and product codes are unique only per tenant                                                                                                                         0.11s  
  ✓ child records are scoped and cross tenant address is rejected                                                                                                                0.13s  

   PASS  Tests\Feature\CreditNoteRefundDetailsTest
  ✓ refund details are saved updated and printed                                                                                                                                 0.12s  

   PASS  Tests\Feature\DdtTest
  ✓ ddt factory creates items                                                                                                                                                    0.11s  

   PASS  Tests\Feature\ExampleTest
  ✓ the application returns a successful response                                                                                                                                0.11s  

   PASS  Tests\Feature\FinancialInventorySubjectTest
  ✓ financial summary uses actual receipts and open schedule balances                                                                                                            0.25s  
  ✓ delivery updates inventory once and reverses when ddt is reopened                                                                                                            0.24s  
  ✓ delivery is rejected without changing inventory when stock is insufficient                                                                                                   0.10s  
  ✓ manual inventory movements and counts update stock and ledger                                                                                                                0.17s  
  ✓ customer and supplier routes update the same subject without losing roles                                                                                                    0.11s  

   FAIL  Tests\Feature\HomeRedirectTest
  ⨯ home redirects to login for guests                                                                                                                                           0.08s  

   PASS  Tests\Feature\InvoicePdfDetailsTest
  ✓ invoice pdf includes payment schedule bank and vat summary                                                                                                                   0.22s  

   PASS  Tests\Feature\PassiveInvoiceNewProductTest
  ✓ selecting new product creates product and stock movement                                                                                                                     0.24s  

   PASS  Tests\Feature\PassiveInvoiceProductMatchingTest
  ✓ manual selection learns supplier description and code aliases                                                                                                                0.14s  
  ✓ matching uses supplier code alias before description or sku                                                                                                                  0.16s  
  ✓ fuzzy match remains a suggestion and does not create alias                                                                                                                   0.10s  
  ✓ unmatched products review page lists rows and suggestions                                                                                                                    0.07s  
  ✓ resolving unmatched product creates aliases updates line and removes queue entry                                                                                             0.17s  
  ✓ ignoring unmatched product marks row ignored and updates source line                                                                                                         0.17s  
  ✓ backfill command creates supplier code aliases from historical lines                                                                                                         0.10s  
  ✓ statistics page shows matching report and review statuses                                                                                                                    0.17s  

   FAIL  Tests\Feature\PassiveInvoiceReopenAuditTest
  ⨯ reopen writes audit log on success                                                                                                                                           0.05s  
  ⨯ reopen writes audit log on failure                                                                                                                                           0.03s  

   FAIL  Tests\Feature\PassiveInvoiceWorkflowTest
  ⨯ update lines only processes handled lines when automatic steps succeed with data set "unhandled line remains received"                                                       0.03s  
  ⨯ update lines only processes handled lines when automatic steps succeed with data set "explicit no-product line is processed"                                                 0.03s  
  ⨯ update lines keeps invoice received when automatic steps fail                                                                                                                0.03s  

   FAIL  Tests\Feature\PasswordResetTest
  ⨯ forgot password page is accessible for guests                                                                                                                                0.10s  
  ⨯ reset link is sent for existing user                                                                                                                                         0.07s  
  ⨯ user can reset password with valid token                                                                                                                                     0.09s  

   PASS  Tests\Feature\PlatformAccountFoundationTest
  ✓ platform account can have both separate platform roles                                                                                                                       0.13s  
  ✓ platform role cannot be assigned to a business user                                                                                                                          0.13s  
  ✓ platform admin does not inherit the support role                                                                                                                             0.07s  
  ✓ business user management does not list or accept platform roles                                                                                                              0.16s  

   PASS  Tests\Feature\ProcessingTypeHttpTest
  ✓ processing type crud routes work                                                                                                                                             0.17s  

   PASS  Tests\Feature\QuoteConversionTest
  ✓ order created when quote status changes to accepted                                                                                                                          0.21s  

   PASS  Tests\Feature\SalesAgentFeatureTest
  ✓ admin can create an agent and send reset password                                                                                                                            0.35s  
  ✓ admin can create sales case assigned to agent                                                                                                                                0.17s  
  ✓ assigned agent can accept and mark sales case as won                                                                                                                         0.12s  

   PASS  Tests\Feature\SalesCaseQuoteVersioningTest
  ✓ agent updates create new quote versions for sales cases                                                                                                                      0.45s  

   FAIL  Tests\Feature\TenantContextTest
  ✓ context is resolved from each authenticated account with data set "web"                                                                                                      0.07s  
  ✓ context is resolved from each authenticated account with data set "worker"                                                                                                   0.05s  
  ✓ context is resolved from each authenticated account with data set "agent"                                                                                                    0.06s  
  ✓ business routes reject missing and suspended tenants before binding with data set "web"                                                                                      0.14s  
  ✓ business routes reject missing and suspended tenants before binding with data set "worker"                                                                                   0.09s  
  ✓ business routes reject missing and suspended tenants before binding with data set "agent"                                                                                    0.08s  
  ✓ home allows guests but checks the tenant of authenticated users                                                                                                              0.06s  
  ✓ another tenant is not authorized                                                                                                                                             0.05s  
  ✓ suspended tenant is rejected even if account has stale data                                                                                                                  0.07s  
  ✓ account without tenant is rejected                                                                                                                                           0.03s  
  ✓ unauthenticated account is rejected                                                                                                                                          0.02s  
  ✓ unknown guard is rejected                                                                                                                                                    0.02s  
  ✓ current membership is reloaded from the database                                                                                                                             0.06s  
  ✓ inactive portal account is rejected                                                                                                                                          0.05s  
  ✓ context must be cleared before switching accounts                                                                                                                            0.08s  
  ✓ middleware resolves before binding and clears between requests                                                                                                               0.07s  
  ✓ middleware clears context when downstream fails                                                                                                                              0.06s  
  ⨯ test seeder creates two tenants without touching existing records                                                                                                            0.06s  
  ✓ job context is isolated and cleared between jobs                                                                                                                             0.05s  
  ✓ job context is cleared after exception                                                                                                                                       0.07s  
  ✓ job for suspended tenant does not run                                                                                                                                        0.04s  
  ✓ job for missing tenant does not run                                                                                                                                          0.02s  

   PASS  Tests\Feature\TenantTransitionLockTest
  ✓ business requests are blocked before binding even for existing accounts                                                                                                      0.07s  
  ✓ health and login page remain available but login submission is blocked                                                                                                       0.04s  
  ✓ public logo and logout remain available                                                                                                                                      0.08s  
  ✓ business jobs cannot be executed directly with data set #0                                                                                                                   0.02s  
  ✓ business jobs cannot be executed directly with data set #1                                                                                                                   0.02s  
  ✓ business jobs cannot be executed directly with data set #2                                                                                                                   0.02s  
  ✓ business jobs cannot be executed directly with data set #3                                                                                                                   0.02s  
  ✓ business jobs cannot be executed directly with data set #4                                                                                                                   0.02s  
  ✓ queue worker is paused without popping a pending job                                                                                                                         0.04s  
  ✓ scheduler and business commands fail explicitly                                                                                                                              0.03s  

   PASS  Tests\Feature\WorkOrderWorkflowFeatureTest
  ✓ admin can close and reopen a signed workorder                                                                                                                                0.22s  
  ✓ closed workorders are read only for admin and worker                                                                                                                         0.09s  
  ✓ admin can view worker hours report filtered by date range                                                                                                                    0.18s  
  ✓ worker can create update and soft delete owned time entry with audit log                                                                                                     0.16s  
  ✓ worker cannot edit or delete another workers time entry                                                                                                                      0.09s  
  ✓ worker can create multiple ddts for an assigned workorder                                                                                                                    0.22s  
  ✓ ticket subscription recalculates minutes on worker update and delete                                                                                                         0.31s  
  ✓ ticket subscription recalculates deferred minutes on worker update and delete                                                                                                0.32s  
  ────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Unit\AccountingServiceReceivedInvoiceStatusTest > sync received invoice archive status archives fully paid invoice                            AuthorizationException   
  Contesto aziendale obbligatorio.

  at app/Models/Concerns/BelongsToTenant.php:30
     26▕         static::creating(function ($model): void {
     27▕             try {
     28▕                 $tenantId = app(TenantContext::class)->current()->getKey();
     29▕             } catch (LogicException) {
  ➜  30▕                 throw new AuthorizationException('Contesto aziendale obbligatorio.');
     31▕             }
     32▕ 
     33▕             if ($model->tenant_id !== null && (int) $model->tenant_id !== (int) $tenantId) {
     34▕                 throw new AuthorizationException('Impossibile creare il record in un altro tenant.');

  1   app/Models/Concerns/BelongsToTenant.php:30
      +13 vendor frames 
  15  tests/Unit/AccountingServiceReceivedInvoiceStatusTest.php:17

  ────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Unit\AccountingServiceReceivedInvoiceStatusTest > sync received invoice archive status does not archive with open balance                     AuthorizationException   
  Contesto aziendale obbligatorio.

  at app/Models/Concerns/BelongsToTenant.php:30
     26▕         static::creating(function ($model): void {
     27▕             try {
     28▕                 $tenantId = app(TenantContext::class)->current()->getKey();
     29▕             } catch (LogicException) {
  ➜  30▕                 throw new AuthorizationException('Contesto aziendale obbligatorio.');
     31▕             }
     32▕ 
     33▕             if ($model->tenant_id !== null && (int) $model->tenant_id !== (int) $tenantId) {
     34▕                 throw new AuthorizationException('Impossibile creare il record in un altro tenant.');

  1   app/Models/Concerns/BelongsToTenant.php:30
      +13 vendor frames 
  15  tests/Unit/AccountingServiceReceivedInvoiceStatusTest.php:53

  ────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Unit\AccountingServiceTest > register prima nota from invoice creates balanced double entry                                                   AuthorizationException   
  Contesto aziendale obbligatorio.

  at app/Models/CompanySetting.php:150
    146▕ 
    147▕         try {
    148▕             $tenantId = $context->current()->getKey();
    149▕         } catch (LogicException) {
  ➜ 150▕             throw new AuthorizationException('Contesto aziendale obbligatorio.');
    151▕         }
    152▕ 
    153▕         return self::query()
    154▕             ->where('tenant_id', $tenantId)

  1   app/Models/CompanySetting.php:150
  2   database/seeders/DbV1AccountingSeeder.php:16

  ────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Unit\AccountingServiceTest > register prima nota from received invoice creates balanced double entry                                          AuthorizationException   
  Contesto aziendale obbligatorio.

  at app/Models/CompanySetting.php:150
    146▕ 
    147▕         try {
    148▕             $tenantId = $context->current()->getKey();
    149▕         } catch (LogicException) {
  ➜ 150▕             throw new AuthorizationException('Contesto aziendale obbligatorio.');
    151▕         }
    152▕ 
    153▕         return self::query()
    154▕             ->where('tenant_id', $tenantId)

  1   app/Models/CompanySetting.php:150
  2   database/seeders/DbV1AccountingSeeder.php:16

  ────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Unit\AccountingServiceTest > register prima nota from received invoice keeps double entry even in simplified mode                             AuthorizationException   
  Contesto aziendale obbligatorio.

  at app/Models/CompanySetting.php:150
    146▕ 
    147▕         try {
    148▕             $tenantId = $context->current()->getKey();
    149▕         } catch (LogicException) {
  ➜ 150▕             throw new AuthorizationException('Contesto aziendale obbligatorio.');
    151▕         }
    152▕ 
    153▕         return self::query()
    154▕             ->where('tenant_id', $tenantId)

  1   app/Models/CompanySetting.php:150
  2   database/seeders/DbV1AccountingSeeder.php:16

  ────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Unit\AccountingServiceTest > register prima nota from invoice supports split payment                                                          AuthorizationException   
  Contesto aziendale obbligatorio.

  at app/Models/CompanySetting.php:150
    146▕ 
    147▕         try {
    148▕             $tenantId = $context->current()->getKey();
    149▕         } catch (LogicException) {
  ➜ 150▕             throw new AuthorizationException('Contesto aziendale obbligatorio.');
    151▕         }
    152▕ 
    153▕         return self::query()
    154▕             ->where('tenant_id', $tenantId)

  1   app/Models/CompanySetting.php:150
  2   database/seeders/DbV1AccountingSeeder.php:16

  ────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Unit\AccountingServiceTest > register prima nota from received invoice supports reverse charge with partial deductibility                     AuthorizationException   
  Contesto aziendale obbligatorio.

  at app/Models/CompanySetting.php:150
    146▕ 
    147▕         try {
    148▕             $tenantId = $context->current()->getKey();
    149▕         } catch (LogicException) {
  ➜ 150▕             throw new AuthorizationException('Contesto aziendale obbligatorio.');
    151▕         }
    152▕ 
    153▕         return self::query()
    154▕             ->where('tenant_id', $tenantId)

  1   app/Models/CompanySetting.php:150
  2   database/seeders/DbV1AccountingSeeder.php:16

  ────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Unit\AgendaServiceRecurrenceTest > it creates the next recurring item when completed                                                          AuthorizationException   
  Contesto aziendale obbligatorio.

  at app/Models/Concerns/BelongsToTenant.php:30
     26▕         static::creating(function ($model): void {
     27▕             try {
     28▕                 $tenantId = app(TenantContext::class)->current()->getKey();
     29▕             } catch (LogicException) {
  ➜  30▕                 throw new AuthorizationException('Contesto aziendale obbligatorio.');
     31▕             }
     32▕ 
     33▕             if ($model->tenant_id !== null && (int) $model->tenant_id !== (int) $tenantId) {
     34▕                 throw new AuthorizationException('Impossibile creare il record in un altro tenant.');

  1   app/Models/Concerns/BelongsToTenant.php:30
      +10 vendor frames 
  12  tests/Unit/AgendaServiceRecurrenceTest.php:16

  ────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Unit\AgendaServiceRecurrenceTest > it does not create duplicate recurring items for the same source                                           AuthorizationException   
  Contesto aziendale obbligatorio.

  at app/Models/Concerns/BelongsToTenant.php:30
     26▕         static::creating(function ($model): void {
     27▕             try {
     28▕                 $tenantId = app(TenantContext::class)->current()->getKey();
     29▕             } catch (LogicException) {
  ➜  30▕                 throw new AuthorizationException('Contesto aziendale obbligatorio.');
     31▕             }
     32▕ 
     33▕             if ($model->tenant_id !== null && (int) $model->tenant_id !== (int) $tenantId) {
     34▕                 throw new AuthorizationException('Impossibile creare il record in un altro tenant.');

  1   app/Models/Concerns/BelongsToTenant.php:30
      +10 vendor frames 
  12  tests/Unit/AgendaServiceRecurrenceTest.php:44

  ────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Unit\PassiveInvoiceReopenTest > reopen received invoice reverts inventory and resets classification                                           AuthorizationException   
  Contesto aziendale obbligatorio.

  at app/Models/Concerns/BelongsToTenant.php:30
     26▕         static::creating(function ($model): void {
     27▕             try {
     28▕                 $tenantId = app(TenantContext::class)->current()->getKey();
     29▕             } catch (LogicException) {
  ➜  30▕                 throw new AuthorizationException('Contesto aziendale obbligatorio.');
     31▕             }
     32▕ 
     33▕             if ($model->tenant_id !== null && (int) $model->tenant_id !== (int) $tenantId) {
     34▕                 throw new AuthorizationException('Impossibile creare il record in un altro tenant.');

  1   app/Models/Concerns/BelongsToTenant.php:30
      +13 vendor frames 
  15  tests/Unit/PassiveInvoiceReopenTest.php:22

  ────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Unit\PassiveInvoiceReopenTest > reopen received invoice is blocked when stock would go negative                                               AuthorizationException   
  Contesto aziendale obbligatorio.

  at app/Models/Concerns/BelongsToTenant.php:30
     26▕         static::creating(function ($model): void {
     27▕             try {
     28▕                 $tenantId = app(TenantContext::class)->current()->getKey();
     29▕             } catch (LogicException) {
  ➜  30▕                 throw new AuthorizationException('Contesto aziendale obbligatorio.');
     31▕             }
     32▕ 
     33▕             if ($model->tenant_id !== null && (int) $model->tenant_id !== (int) $tenantId) {
     34▕                 throw new AuthorizationException('Impossibile creare il record in un altro tenant.');

  1   app/Models/Concerns/BelongsToTenant.php:30
      +13 vendor frames 
  15  tests/Unit/PassiveInvoiceReopenTest.php:115

  ────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Unit\PassiveInvoiceReopenTest > reopen received invoice removes payments and payment entries                                                  AuthorizationException   
  Contesto aziendale obbligatorio.

  at app/Models/Concerns/BelongsToTenant.php:30
     26▕         static::creating(function ($model): void {
     27▕             try {
     28▕                 $tenantId = app(TenantContext::class)->current()->getKey();
     29▕             } catch (LogicException) {
  ➜  30▕                 throw new AuthorizationException('Contesto aziendale obbligatorio.');
     31▕             }
     32▕ 
     33▕             if ($model->tenant_id !== null && (int) $model->tenant_id !== (int) $tenantId) {
     34▕                 throw new AuthorizationException('Impossibile creare il record in un altro tenant.');

  1   app/Models/Concerns/BelongsToTenant.php:30
      +13 vendor frames 
  15  tests/Unit/PassiveInvoiceReopenTest.php:171

  ────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Feature\AgendaItemPermissionsTest > agent can manage only owned or specifically assigned items                                                AuthorizationException   
  Contesto aziendale obbligatorio.

  at app/Models/Concerns/BelongsToTenant.php:30
     26▕         static::creating(function ($model): void {
     27▕             try {
     28▕                 $tenantId = app(TenantContext::class)->current()->getKey();
     29▕             } catch (LogicException) {
  ➜  30▕                 throw new AuthorizationException('Contesto aziendale obbligatorio.');
     31▕             }
     32▕ 
     33▕             if ($model->tenant_id !== null && (int) $model->tenant_id !== (int) $tenantId) {
     34▕                 throw new AuthorizationException('Impossibile creare il record in un altro tenant.');

  1   app/Models/Concerns/BelongsToTenant.php:30
      +11 vendor frames 
  13  tests/Feature/AgendaItemPermissionsTest.php:144

  ────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Feature\AgendaItemPermissionsTest > worker can manage only owned or specifically assigned items                                               AuthorizationException   
  Contesto aziendale obbligatorio.

  at app/Models/Concerns/BelongsToTenant.php:30
     26▕         static::creating(function ($model): void {
     27▕             try {
     28▕                 $tenantId = app(TenantContext::class)->current()->getKey();
     29▕             } catch (LogicException) {
  ➜  30▕                 throw new AuthorizationException('Contesto aziendale obbligatorio.');
     31▕             }
     32▕ 
     33▕             if ($model->tenant_id !== null && (int) $model->tenant_id !== (int) $tenantId) {
     34▕                 throw new AuthorizationException('Impossibile creare il record in un altro tenant.');

  1   app/Models/Concerns/BelongsToTenant.php:30
      +11 vendor frames 
  13  tests/Feature/AgendaItemPermissionsTest.php:144

  ────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Feature\AgendaItemPermissionsTest > reminder recipients include admins and specific assignee                                                  AuthorizationException   
  Contesto aziendale obbligatorio.

  at app/Models/Concerns/BelongsToTenant.php:30
     26▕         static::creating(function ($model): void {
     27▕             try {
     28▕                 $tenantId = app(TenantContext::class)->current()->getKey();
     29▕             } catch (LogicException) {
  ➜  30▕                 throw new AuthorizationException('Contesto aziendale obbligatorio.');
     31▕             }
     32▕ 
     33▕             if ($model->tenant_id !== null && (int) $model->tenant_id !== (int) $tenantId) {
     34▕                 throw new AuthorizationException('Impossibile creare il record in un altro tenant.');

  1   app/Models/Concerns/BelongsToTenant.php:30
      +11 vendor frames 
  13  tests/Feature/AgendaItemPermissionsTest.php:144

  ────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Feature\HomeRedirectTest > home redirects to login for guests                                                                                                          
  Expected response status code [201, 301, 302, 303, 307, 308] but received 200.
Failed asserting that false is true.

  at tests/Feature/HomeRedirectTest.php:11
      7▕ class HomeRedirectTest extends TestCase
      8▕ {
      9▕     public function test_home_redirects_to_login_for_guests(): void
     10▕     {
  ➜  11▕         $this->get('/')->assertRedirect(route('login'));
     12▕     }
     13▕ }
     14▕ 

  ────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Feature\PassiveInvoiceReopenAuditTest > reopen writes audit log on success                                                                    AuthorizationException   
  Contesto aziendale obbligatorio.

  at app/Models/Concerns/BelongsToTenant.php:30
     26▕         static::creating(function ($model): void {
     27▕             try {
     28▕                 $tenantId = app(TenantContext::class)->current()->getKey();
     29▕             } catch (LogicException) {
  ➜  30▕                 throw new AuthorizationException('Contesto aziendale obbligatorio.');
     31▕             }
     32▕ 
     33▕             if ($model->tenant_id !== null && (int) $model->tenant_id !== (int) $tenantId) {
     34▕                 throw new AuthorizationException('Impossibile creare il record in un altro tenant.');

  1   app/Models/Concerns/BelongsToTenant.php:30
      +13 vendor frames 
  15  tests/Feature/PassiveInvoiceReopenAuditTest.php:21

  ────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Feature\PassiveInvoiceReopenAuditTest > reopen writes audit log on failure                                                                    AuthorizationException   
  Contesto aziendale obbligatorio.

  at app/Models/Concerns/BelongsToTenant.php:30
     26▕         static::creating(function ($model): void {
     27▕             try {
     28▕                 $tenantId = app(TenantContext::class)->current()->getKey();
     29▕             } catch (LogicException) {
  ➜  30▕                 throw new AuthorizationException('Contesto aziendale obbligatorio.');
     31▕             }
     32▕ 
     33▕             if ($model->tenant_id !== null && (int) $model->tenant_id !== (int) $tenantId) {
     34▕                 throw new AuthorizationException('Impossibile creare il record in un altro tenant.');

  1   app/Models/Concerns/BelongsToTenant.php:30
      +13 vendor frames 
  15  tests/Feature/PassiveInvoiceReopenAuditTest.php:84

  ────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Feature\PassiveInvoiceWorkflowTest > update lines only processes handled lines when automatic steps succeed with data set "unhandled line r…  AuthorizationException   
  Contesto aziendale obbligatorio.

  at app/Models/Concerns/BelongsToTenant.php:30
     26▕         static::creating(function ($model): void {
     27▕             try {
     28▕                 $tenantId = app(TenantContext::class)->current()->getKey();
     29▕             } catch (LogicException) {
  ➜  30▕                 throw new AuthorizationException('Contesto aziendale obbligatorio.');
     31▕             }
     32▕ 
     33▕             if ($model->tenant_id !== null && (int) $model->tenant_id !== (int) $tenantId) {
     34▕                 throw new AuthorizationException('Impossibile creare il record in un altro tenant.');

  1   app/Models/Concerns/BelongsToTenant.php:30
      +13 vendor frames 
  15  tests/Feature/PassiveInvoiceWorkflowTest.php:28

  ────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Feature\PassiveInvoiceWorkflowTest > update lines only processes handled lines when automatic steps succeed with data set "explicit no-prod…  AuthorizationException   
  Contesto aziendale obbligatorio.

  at app/Models/Concerns/BelongsToTenant.php:30
     26▕         static::creating(function ($model): void {
     27▕             try {
     28▕                 $tenantId = app(TenantContext::class)->current()->getKey();
     29▕             } catch (LogicException) {
  ➜  30▕                 throw new AuthorizationException('Contesto aziendale obbligatorio.');
     31▕             }
     32▕ 
     33▕             if ($model->tenant_id !== null && (int) $model->tenant_id !== (int) $tenantId) {
     34▕                 throw new AuthorizationException('Impossibile creare il record in un altro tenant.');

  1   app/Models/Concerns/BelongsToTenant.php:30
      +13 vendor frames 
  15  tests/Feature/PassiveInvoiceWorkflowTest.php:28

  ────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Feature\PassiveInvoiceWorkflowTest > update lines keeps invoice received when automatic steps fail                                            AuthorizationException   
  Contesto aziendale obbligatorio.

  at app/Models/Concerns/BelongsToTenant.php:30
     26▕         static::creating(function ($model): void {
     27▕             try {
     28▕                 $tenantId = app(TenantContext::class)->current()->getKey();
     29▕             } catch (LogicException) {
  ➜  30▕                 throw new AuthorizationException('Contesto aziendale obbligatorio.');
     31▕             }
     32▕ 
     33▕             if ($model->tenant_id !== null && (int) $model->tenant_id !== (int) $tenantId) {
     34▕                 throw new AuthorizationException('Impossibile creare il record in un altro tenant.');

  1   app/Models/Concerns/BelongsToTenant.php:30
      +13 vendor frames 
  15  tests/Feature/PassiveInvoiceWorkflowTest.php:99

  ────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Feature\PasswordResetTest > forgot password page is accessible for guests                                                                                              
  Expected response status code [200] but received 302.
Failed asserting that 302 is identical to 200.

  at tests/Feature/PasswordResetTest.php:21
     17▕     public function test_forgot_password_page_is_accessible_for_guests(): void
     18▕     {
     19▕         $response = $this->get(route('password.request'));
     20▕ 
  ➜  21▕         $response->assertOk();
     22▕         $response->assertSee('Reset password');
     23▕     }
     24▕ 
     25▕     public function test_reset_link_is_sent_for_existing_user(): void

  ────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Feature\PasswordResetTest > reset link is sent for existing user                                                                                                       
  Session is missing expected key [success].
Failed asserting that false is true.

  at tests/Feature/PasswordResetTest.php:35
     31▕         $response = $this->post(route('password.email'), [
     32▕             'email' => $user->email,
     33▕         ]);
     34▕ 
  ➜  35▕         $response->assertSessionHas('success');
     36▕         Notification::assertSentTo($user, ResetPassword::class);
     37▕     }
     38▕ 
     39▕     public function test_user_can_reset_password_with_valid_token(): void

  ────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Feature\PasswordResetTest > user can reset password with valid token                                                                                                   
  Failed asserting that two strings are equal.
  -'http://localhost/login'
  +'http://localhost/dashboard'
  

  at tests/Feature/PasswordResetTest.php:53
     49▕             'password' => $newPassword,
     50▕             'password_confirmation' => $newPassword,
     51▕         ]);
     52▕ 
  ➜  53▕         $response->assertRedirect(route('login'));
     54▕         $response->assertSessionHas('success');
     55▕ 
     56▕         $user->refresh();
     57▕         $this->assertTrue(Hash::check($newPassword, $user->password));

  ────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────────  
   FAILED  Tests\Feature\TenantContextTest > test seeder creates two tenants without touching existing records                                                                          
  Failed asserting that 5 is identical to 3.

  at tests/Feature/TenantContextTest.php:212
    208▕         $existingFixture = Tenant::create(['name' => 'Azienda prova A', 'status' => Tenant::STATUS_SUSPENDED]);
    209▕         $this->seed(TenantTestSeeder::class);
    210▕         $this->seed(TenantTestSeeder::class);
    211▕ 
  ➜ 212▕         $this->assertSame(3, Tenant::count());
    213▕         $this->assertSame(Tenant::STATUS_SUSPENDED, $existing->fresh()->status);
    214▕         $this->assertSame(Tenant::STATUS_SUSPENDED, $existingFixture->fresh()->status);
    215▕     }
    216▕ 

  1   tests/Feature/TenantContextTest.php:212


  Tests:    25 failed, 119 passed (557 assertions)
  Duration: 78.11s


giovanni@laravelubuntu:~/progetti/gestiolab-tenant$ ./vendor/bin/phpunit --filter='(AccountingServiceReceivedInvoiceStatusTest|AccountingServiceTest|AgendaServiceRecurrenceTest|PassiveInvoiceReopenTest|AgendaItemPermissionsTest|HomeRedirectTest|PassiveInvoiceReopenAuditTest|PassiveInvoiceWorkflowTest|PasswordResetTest|TenantContextTest)' --debug
PHPUnit Started (PHPUnit 11.5.51 using PHP 8.4.5 (cli) on Linux)
Test Runner Configured
Bootstrap Finished (/home/giovanni/progetti/gestiolab-tenant/vendor/autoload.php)
Event Facade Sealed
Data Provider Method Called (Tests\Feature\AccountEmailConflictAuditTest::accountPairs for test method Tests\Feature\AccountEmailConflictAuditTest::test_audit_finds_collisions_for_each_pair_of_account_types)
Data Provider Method Finished for Tests\Feature\AccountEmailConflictAuditTest::test_audit_finds_collisions_for_each_pair_of_account_types:
- Tests\Feature\AccountEmailConflictAuditTest::accountPairs
Data Provider Method Called (Tests\Feature\PassiveInvoiceWorkflowTest::lineHandlingCases for test method Tests\Feature\PassiveInvoiceWorkflowTest::test_update_lines_only_processes_handled_lines_when_automatic_steps_succeed)
Data Provider Method Finished for Tests\Feature\PassiveInvoiceWorkflowTest::test_update_lines_only_processes_handled_lines_when_automatic_steps_succeed:
- Tests\Feature\PassiveInvoiceWorkflowTest::lineHandlingCases
Data Provider Method Called (Tests\Feature\TenantContextTest::guards for test method Tests\Feature\TenantContextTest::test_context_is_resolved_from_each_authenticated_account)
Data Provider Method Finished for Tests\Feature\TenantContextTest::test_context_is_resolved_from_each_authenticated_account:
- Tests\Feature\TenantContextTest::guards
Data Provider Method Called (Tests\Feature\TenantContextTest::guardedBusinessRoutes for test method Tests\Feature\TenantContextTest::test_business_routes_reject_missing_and_suspended_tenants_before_binding)
Data Provider Method Finished for Tests\Feature\TenantContextTest::test_business_routes_reject_missing_and_suspended_tenants_before_binding:
- Tests\Feature\TenantContextTest::guardedBusinessRoutes
Data Provider Method Called (Tests\Feature\TenantTransitionLockTest::jobs for test method Tests\Feature\TenantTransitionLockTest::test_business_jobs_cannot_be_executed_directly)
Data Provider Method Finished for Tests\Feature\TenantTransitionLockTest::test_business_jobs_cannot_be_executed_directly:
- Tests\Feature\TenantTransitionLockTest::jobs
Test Suite Loaded (144 tests)
Test Runner Started
Test Suite Sorted
Test Suite Filtered (47 tests)
Test Runner Execution Started (47 tests)
Test Suite Started (/home/giovanni/progetti/gestiolab-tenant/phpunit.xml, 47 tests)
Test Suite Started (Unit, 12 tests)
Test Suite Started (Tests\Unit\AccountingServiceReceivedInvoiceStatusTest, 2 tests)
Test Preparation Started (Tests\Unit\AccountingServiceReceivedInvoiceStatusTest::test_sync_received_invoice_archive_status_archives_fully_paid_invoice)
Before Test Method Called (Tests\Unit\AccountingServiceReceivedInvoiceStatusTest::setUp)
Before Test Method Finished:
- Tests\Unit\AccountingServiceReceivedInvoiceStatusTest::setUp
Test Prepared (Tests\Unit\AccountingServiceReceivedInvoiceStatusTest::test_sync_received_invoice_archive_status_archives_fully_paid_invoice)
Test Errored (Tests\Unit\AccountingServiceReceivedInvoiceStatusTest::test_sync_received_invoice_archive_status_archives_fully_paid_invoice)
Contesto aziendale obbligatorio.
After Test Method Called (Tests\Unit\AccountingServiceReceivedInvoiceStatusTest::tearDown)
After Test Method Finished:
- Tests\Unit\AccountingServiceReceivedInvoiceStatusTest::tearDown
Test Finished (Tests\Unit\AccountingServiceReceivedInvoiceStatusTest::test_sync_received_invoice_archive_status_archives_fully_paid_invoice)
Test Preparation Started (Tests\Unit\AccountingServiceReceivedInvoiceStatusTest::test_sync_received_invoice_archive_status_does_not_archive_with_open_balance)
Before Test Method Called (Tests\Unit\AccountingServiceReceivedInvoiceStatusTest::setUp)
Before Test Method Finished:
- Tests\Unit\AccountingServiceReceivedInvoiceStatusTest::setUp
Test Prepared (Tests\Unit\AccountingServiceReceivedInvoiceStatusTest::test_sync_received_invoice_archive_status_does_not_archive_with_open_balance)
Test Errored (Tests\Unit\AccountingServiceReceivedInvoiceStatusTest::test_sync_received_invoice_archive_status_does_not_archive_with_open_balance)
Contesto aziendale obbligatorio.
After Test Method Called (Tests\Unit\AccountingServiceReceivedInvoiceStatusTest::tearDown)
After Test Method Finished:
- Tests\Unit\AccountingServiceReceivedInvoiceStatusTest::tearDown
Test Finished (Tests\Unit\AccountingServiceReceivedInvoiceStatusTest::test_sync_received_invoice_archive_status_does_not_archive_with_open_balance)
After Last Test Method Called (Tests\Unit\AccountingServiceReceivedInvoiceStatusTest::tearDownAfterClass)
After Last Test Method Finished:
- Tests\Unit\AccountingServiceReceivedInvoiceStatusTest::tearDownAfterClass
Test Suite Finished (Tests\Unit\AccountingServiceReceivedInvoiceStatusTest, 2 tests)
Test Suite Started (Tests\Unit\AccountingServiceTest, 5 tests)
Test Preparation Started (Tests\Unit\AccountingServiceTest::test_register_prima_nota_from_invoice_creates_balanced_double_entry)
Before Test Method Called (Tests\Unit\AccountingServiceTest::setUp)
Before Test Method Finished:
- Tests\Unit\AccountingServiceTest::setUp
Test Prepared (Tests\Unit\AccountingServiceTest::test_register_prima_nota_from_invoice_creates_balanced_double_entry)
Test Errored (Tests\Unit\AccountingServiceTest::test_register_prima_nota_from_invoice_creates_balanced_double_entry)
Contesto aziendale obbligatorio.
After Test Method Called (Tests\Unit\AccountingServiceTest::tearDown)
After Test Method Finished:
- Tests\Unit\AccountingServiceTest::tearDown
Test Finished (Tests\Unit\AccountingServiceTest::test_register_prima_nota_from_invoice_creates_balanced_double_entry)
Test Preparation Started (Tests\Unit\AccountingServiceTest::test_register_prima_nota_from_received_invoice_creates_balanced_double_entry)
Before Test Method Called (Tests\Unit\AccountingServiceTest::setUp)
Before Test Method Finished:
- Tests\Unit\AccountingServiceTest::setUp
Test Prepared (Tests\Unit\AccountingServiceTest::test_register_prima_nota_from_received_invoice_creates_balanced_double_entry)
Test Errored (Tests\Unit\AccountingServiceTest::test_register_prima_nota_from_received_invoice_creates_balanced_double_entry)
Contesto aziendale obbligatorio.
After Test Method Called (Tests\Unit\AccountingServiceTest::tearDown)
After Test Method Finished:
- Tests\Unit\AccountingServiceTest::tearDown
Test Finished (Tests\Unit\AccountingServiceTest::test_register_prima_nota_from_received_invoice_creates_balanced_double_entry)
Test Preparation Started (Tests\Unit\AccountingServiceTest::test_register_prima_nota_from_received_invoice_keeps_double_entry_even_in_simplified_mode)
Before Test Method Called (Tests\Unit\AccountingServiceTest::setUp)
Before Test Method Finished:
- Tests\Unit\AccountingServiceTest::setUp
Test Prepared (Tests\Unit\AccountingServiceTest::test_register_prima_nota_from_received_invoice_keeps_double_entry_even_in_simplified_mode)
Test Errored (Tests\Unit\AccountingServiceTest::test_register_prima_nota_from_received_invoice_keeps_double_entry_even_in_simplified_mode)
Contesto aziendale obbligatorio.
After Test Method Called (Tests\Unit\AccountingServiceTest::tearDown)
After Test Method Finished:
- Tests\Unit\AccountingServiceTest::tearDown
Test Finished (Tests\Unit\AccountingServiceTest::test_register_prima_nota_from_received_invoice_keeps_double_entry_even_in_simplified_mode)
Test Preparation Started (Tests\Unit\AccountingServiceTest::test_register_prima_nota_from_invoice_supports_split_payment)
Before Test Method Called (Tests\Unit\AccountingServiceTest::setUp)
Before Test Method Finished:
- Tests\Unit\AccountingServiceTest::setUp
Test Prepared (Tests\Unit\AccountingServiceTest::test_register_prima_nota_from_invoice_supports_split_payment)
Test Errored (Tests\Unit\AccountingServiceTest::test_register_prima_nota_from_invoice_supports_split_payment)
Contesto aziendale obbligatorio.
After Test Method Called (Tests\Unit\AccountingServiceTest::tearDown)
After Test Method Finished:
- Tests\Unit\AccountingServiceTest::tearDown
Test Finished (Tests\Unit\AccountingServiceTest::test_register_prima_nota_from_invoice_supports_split_payment)
Test Preparation Started (Tests\Unit\AccountingServiceTest::test_register_prima_nota_from_received_invoice_supports_reverse_charge_with_partial_deductibility)
Before Test Method Called (Tests\Unit\AccountingServiceTest::setUp)
Before Test Method Finished:
- Tests\Unit\AccountingServiceTest::setUp
Test Prepared (Tests\Unit\AccountingServiceTest::test_register_prima_nota_from_received_invoice_supports_reverse_charge_with_partial_deductibility)
Test Errored (Tests\Unit\AccountingServiceTest::test_register_prima_nota_from_received_invoice_supports_reverse_charge_with_partial_deductibility)
Contesto aziendale obbligatorio.
After Test Method Called (Tests\Unit\AccountingServiceTest::tearDown)
After Test Method Finished:
- Tests\Unit\AccountingServiceTest::tearDown
Test Finished (Tests\Unit\AccountingServiceTest::test_register_prima_nota_from_received_invoice_supports_reverse_charge_with_partial_deductibility)
After Last Test Method Called (Tests\Unit\AccountingServiceTest::tearDownAfterClass)
After Last Test Method Finished:
- Tests\Unit\AccountingServiceTest::tearDownAfterClass
Test Suite Finished (Tests\Unit\AccountingServiceTest, 5 tests)
Test Suite Started (Tests\Unit\AgendaServiceRecurrenceTest, 2 tests)
Test Preparation Started (Tests\Unit\AgendaServiceRecurrenceTest::test_it_creates_the_next_recurring_item_when_completed)
Before Test Method Called (Tests\Unit\AgendaServiceRecurrenceTest::setUp)
Before Test Method Finished:
- Tests\Unit\AgendaServiceRecurrenceTest::setUp
Test Prepared (Tests\Unit\AgendaServiceRecurrenceTest::test_it_creates_the_next_recurring_item_when_completed)
Test Errored (Tests\Unit\AgendaServiceRecurrenceTest::test_it_creates_the_next_recurring_item_when_completed)
Contesto aziendale obbligatorio.
After Test Method Called (Tests\Unit\AgendaServiceRecurrenceTest::tearDown)
After Test Method Finished:
- Tests\Unit\AgendaServiceRecurrenceTest::tearDown
Test Finished (Tests\Unit\AgendaServiceRecurrenceTest::test_it_creates_the_next_recurring_item_when_completed)
Test Preparation Started (Tests\Unit\AgendaServiceRecurrenceTest::test_it_does_not_create_duplicate_recurring_items_for_the_same_source)
Before Test Method Called (Tests\Unit\AgendaServiceRecurrenceTest::setUp)
Before Test Method Finished:
- Tests\Unit\AgendaServiceRecurrenceTest::setUp
Test Prepared (Tests\Unit\AgendaServiceRecurrenceTest::test_it_does_not_create_duplicate_recurring_items_for_the_same_source)
Test Errored (Tests\Unit\AgendaServiceRecurrenceTest::test_it_does_not_create_duplicate_recurring_items_for_the_same_source)
Contesto aziendale obbligatorio.
After Test Method Called (Tests\Unit\AgendaServiceRecurrenceTest::tearDown)
After Test Method Finished:
- Tests\Unit\AgendaServiceRecurrenceTest::tearDown
Test Finished (Tests\Unit\AgendaServiceRecurrenceTest::test_it_does_not_create_duplicate_recurring_items_for_the_same_source)
After Last Test Method Called (Tests\Unit\AgendaServiceRecurrenceTest::tearDownAfterClass)
After Last Test Method Finished:
- Tests\Unit\AgendaServiceRecurrenceTest::tearDownAfterClass
Test Suite Finished (Tests\Unit\AgendaServiceRecurrenceTest, 2 tests)
Test Suite Started (Tests\Unit\PassiveInvoiceReopenTest, 3 tests)
Test Preparation Started (Tests\Unit\PassiveInvoiceReopenTest::test_reopen_received_invoice_reverts_inventory_and_resets_classification)
Before Test Method Called (Tests\Unit\PassiveInvoiceReopenTest::setUp)
Before Test Method Finished:
- Tests\Unit\PassiveInvoiceReopenTest::setUp
Test Prepared (Tests\Unit\PassiveInvoiceReopenTest::test_reopen_received_invoice_reverts_inventory_and_resets_classification)
Test Errored (Tests\Unit\PassiveInvoiceReopenTest::test_reopen_received_invoice_reverts_inventory_and_resets_classification)
Contesto aziendale obbligatorio.
After Test Method Called (Tests\Unit\PassiveInvoiceReopenTest::tearDown)
After Test Method Finished:
- Tests\Unit\PassiveInvoiceReopenTest::tearDown
Test Finished (Tests\Unit\PassiveInvoiceReopenTest::test_reopen_received_invoice_reverts_inventory_and_resets_classification)
Test Preparation Started (Tests\Unit\PassiveInvoiceReopenTest::test_reopen_received_invoice_is_blocked_when_stock_would_go_negative)
Before Test Method Called (Tests\Unit\PassiveInvoiceReopenTest::setUp)
Before Test Method Finished:
- Tests\Unit\PassiveInvoiceReopenTest::setUp
Test Prepared (Tests\Unit\PassiveInvoiceReopenTest::test_reopen_received_invoice_is_blocked_when_stock_would_go_negative)
Test Errored (Tests\Unit\PassiveInvoiceReopenTest::test_reopen_received_invoice_is_blocked_when_stock_would_go_negative)
Contesto aziendale obbligatorio.
After Test Method Called (Tests\Unit\PassiveInvoiceReopenTest::tearDown)
After Test Method Finished:
- Tests\Unit\PassiveInvoiceReopenTest::tearDown
Test Finished (Tests\Unit\PassiveInvoiceReopenTest::test_reopen_received_invoice_is_blocked_when_stock_would_go_negative)
Test Preparation Started (Tests\Unit\PassiveInvoiceReopenTest::test_reopen_received_invoice_removes_payments_and_payment_entries)
Before Test Method Called (Tests\Unit\PassiveInvoiceReopenTest::setUp)
Before Test Method Finished:
- Tests\Unit\PassiveInvoiceReopenTest::setUp
Test Prepared (Tests\Unit\PassiveInvoiceReopenTest::test_reopen_received_invoice_removes_payments_and_payment_entries)
Test Errored (Tests\Unit\PassiveInvoiceReopenTest::test_reopen_received_invoice_removes_payments_and_payment_entries)
Contesto aziendale obbligatorio.
After Test Method Called (Tests\Unit\PassiveInvoiceReopenTest::tearDown)
After Test Method Finished:
- Tests\Unit\PassiveInvoiceReopenTest::tearDown
Test Finished (Tests\Unit\PassiveInvoiceReopenTest::test_reopen_received_invoice_removes_payments_and_payment_entries)
After Last Test Method Called (Tests\Unit\PassiveInvoiceReopenTest::tearDownAfterClass)
After Last Test Method Finished:
- Tests\Unit\PassiveInvoiceReopenTest::tearDownAfterClass
Test Suite Finished (Tests\Unit\PassiveInvoiceReopenTest, 3 tests)
Test Suite Finished (Unit, 12 tests)
Test Suite Started (Feature, 35 tests)
Test Suite Started (Tests\Feature\AgendaItemPermissionsTest, 4 tests)
Test Preparation Started (Tests\Feature\AgendaItemPermissionsTest::test_agent_can_manage_only_owned_or_specifically_assigned_items)
Before Test Method Called (Tests\Feature\AgendaItemPermissionsTest::setUp)
Before Test Method Finished:
- Tests\Feature\AgendaItemPermissionsTest::setUp
Test Prepared (Tests\Feature\AgendaItemPermissionsTest::test_agent_can_manage_only_owned_or_specifically_assigned_items)
Test Errored (Tests\Feature\AgendaItemPermissionsTest::test_agent_can_manage_only_owned_or_specifically_assigned_items)
Contesto aziendale obbligatorio.
After Test Method Called (Tests\Feature\AgendaItemPermissionsTest::tearDown)
After Test Method Finished:
- Tests\Feature\AgendaItemPermissionsTest::tearDown
Test Finished (Tests\Feature\AgendaItemPermissionsTest::test_agent_can_manage_only_owned_or_specifically_assigned_items)
Test Preparation Started (Tests\Feature\AgendaItemPermissionsTest::test_worker_can_manage_only_owned_or_specifically_assigned_items)
Before Test Method Called (Tests\Feature\AgendaItemPermissionsTest::setUp)
Before Test Method Finished:
- Tests\Feature\AgendaItemPermissionsTest::setUp
Test Prepared (Tests\Feature\AgendaItemPermissionsTest::test_worker_can_manage_only_owned_or_specifically_assigned_items)
Test Errored (Tests\Feature\AgendaItemPermissionsTest::test_worker_can_manage_only_owned_or_specifically_assigned_items)
Contesto aziendale obbligatorio.
After Test Method Called (Tests\Feature\AgendaItemPermissionsTest::tearDown)
After Test Method Finished:
- Tests\Feature\AgendaItemPermissionsTest::tearDown
Test Finished (Tests\Feature\AgendaItemPermissionsTest::test_worker_can_manage_only_owned_or_specifically_assigned_items)
Test Preparation Started (Tests\Feature\AgendaItemPermissionsTest::test_reminder_recipients_include_admins_and_specific_assignee)
Before Test Method Called (Tests\Feature\AgendaItemPermissionsTest::setUp)
Before Test Method Finished:
- Tests\Feature\AgendaItemPermissionsTest::setUp
Test Prepared (Tests\Feature\AgendaItemPermissionsTest::test_reminder_recipients_include_admins_and_specific_assignee)
Test Errored (Tests\Feature\AgendaItemPermissionsTest::test_reminder_recipients_include_admins_and_specific_assignee)
Contesto aziendale obbligatorio.
After Test Method Called (Tests\Feature\AgendaItemPermissionsTest::tearDown)
After Test Method Finished:
- Tests\Feature\AgendaItemPermissionsTest::tearDown
Test Finished (Tests\Feature\AgendaItemPermissionsTest::test_reminder_recipients_include_admins_and_specific_assignee)
Test Preparation Started (Tests\Feature\AgendaItemPermissionsTest::test_agenda_dates_are_converted_between_display_timezone_and_utc)
Before Test Method Called (Tests\Feature\AgendaItemPermissionsTest::setUp)
Before Test Method Finished:
- Tests\Feature\AgendaItemPermissionsTest::setUp
Test Prepared (Tests\Feature\AgendaItemPermissionsTest::test_agenda_dates_are_converted_between_display_timezone_and_utc)
After Test Method Called (Tests\Feature\AgendaItemPermissionsTest::tearDown)
After Test Method Finished:
- Tests\Feature\AgendaItemPermissionsTest::tearDown
Test Passed (Tests\Feature\AgendaItemPermissionsTest::test_agenda_dates_are_converted_between_display_timezone_and_utc)
Test Finished (Tests\Feature\AgendaItemPermissionsTest::test_agenda_dates_are_converted_between_display_timezone_and_utc)
After Last Test Method Called (Tests\Feature\AgendaItemPermissionsTest::tearDownAfterClass)
After Last Test Method Finished:
- Tests\Feature\AgendaItemPermissionsTest::tearDownAfterClass
Test Suite Finished (Tests\Feature\AgendaItemPermissionsTest, 4 tests)
Test Suite Started (Tests\Feature\HomeRedirectTest, 1 test)
Test Preparation Started (Tests\Feature\HomeRedirectTest::test_home_redirects_to_login_for_guests)
Before Test Method Called (Tests\Feature\HomeRedirectTest::setUp)
Before Test Method Finished:
- Tests\Feature\HomeRedirectTest::setUp
Test Prepared (Tests\Feature\HomeRedirectTest::test_home_redirects_to_login_for_guests)
Test Failed (Tests\Feature\HomeRedirectTest::test_home_redirects_to_login_for_guests)
Expected response status code [201, 301, 302, 303, 307, 308] but received 200.
Failed asserting that false is true.
After Test Method Called (Tests\Feature\HomeRedirectTest::tearDown)
After Test Method Finished:
- Tests\Feature\HomeRedirectTest::tearDown
Test Finished (Tests\Feature\HomeRedirectTest::test_home_redirects_to_login_for_guests)
After Last Test Method Called (Tests\Feature\HomeRedirectTest::tearDownAfterClass)
After Last Test Method Finished:
- Tests\Feature\HomeRedirectTest::tearDownAfterClass
Test Suite Finished (Tests\Feature\HomeRedirectTest, 1 test)
Test Suite Started (Tests\Feature\PassiveInvoiceReopenAuditTest, 2 tests)
Test Preparation Started (Tests\Feature\PassiveInvoiceReopenAuditTest::test_reopen_writes_audit_log_on_success)
Before Test Method Called (Tests\Feature\PassiveInvoiceReopenAuditTest::setUp)
Before Test Method Finished:
- Tests\Feature\PassiveInvoiceReopenAuditTest::setUp
Test Prepared (Tests\Feature\PassiveInvoiceReopenAuditTest::test_reopen_writes_audit_log_on_success)
Test Errored (Tests\Feature\PassiveInvoiceReopenAuditTest::test_reopen_writes_audit_log_on_success)
Contesto aziendale obbligatorio.
After Test Method Called (Tests\Feature\PassiveInvoiceReopenAuditTest::tearDown)
After Test Method Finished:
- Tests\Feature\PassiveInvoiceReopenAuditTest::tearDown
Test Finished (Tests\Feature\PassiveInvoiceReopenAuditTest::test_reopen_writes_audit_log_on_success)
Test Preparation Started (Tests\Feature\PassiveInvoiceReopenAuditTest::test_reopen_writes_audit_log_on_failure)
Before Test Method Called (Tests\Feature\PassiveInvoiceReopenAuditTest::setUp)
Before Test Method Finished:
- Tests\Feature\PassiveInvoiceReopenAuditTest::setUp
Test Prepared (Tests\Feature\PassiveInvoiceReopenAuditTest::test_reopen_writes_audit_log_on_failure)
Test Errored (Tests\Feature\PassiveInvoiceReopenAuditTest::test_reopen_writes_audit_log_on_failure)
Contesto aziendale obbligatorio.
After Test Method Called (Tests\Feature\PassiveInvoiceReopenAuditTest::tearDown)
After Test Method Finished:
- Tests\Feature\PassiveInvoiceReopenAuditTest::tearDown
Test Finished (Tests\Feature\PassiveInvoiceReopenAuditTest::test_reopen_writes_audit_log_on_failure)
After Last Test Method Called (Tests\Feature\PassiveInvoiceReopenAuditTest::tearDownAfterClass)
After Last Test Method Finished:
- Tests\Feature\PassiveInvoiceReopenAuditTest::tearDownAfterClass
Test Suite Finished (Tests\Feature\PassiveInvoiceReopenAuditTest, 2 tests)
Test Suite Started (Tests\Feature\PassiveInvoiceWorkflowTest, 3 tests)
Test Suite Started (Tests\Feature\PassiveInvoiceWorkflowTest::test_update_lines_only_processes_handled_lines_when_automatic_steps_succeed, 2 tests)
Test Preparation Started (Tests\Feature\PassiveInvoiceWorkflowTest::test_update_lines_only_processes_handled_lines_when_automatic_steps_succeed#unhandled line remains received)
Before Test Method Called (Tests\Feature\PassiveInvoiceWorkflowTest::setUp)
Before Test Method Finished:
- Tests\Feature\PassiveInvoiceWorkflowTest::setUp
Test Prepared (Tests\Feature\PassiveInvoiceWorkflowTest::test_update_lines_only_processes_handled_lines_when_automatic_steps_succeed#unhandled line remains received)
Test Errored (Tests\Feature\PassiveInvoiceWorkflowTest::test_update_lines_only_processes_handled_lines_when_automatic_steps_succeed#unhandled line remains received)
Contesto aziendale obbligatorio.
After Test Method Called (Tests\Feature\PassiveInvoiceWorkflowTest::tearDown)
After Test Method Finished:
- Tests\Feature\PassiveInvoiceWorkflowTest::tearDown
Test Finished (Tests\Feature\PassiveInvoiceWorkflowTest::test_update_lines_only_processes_handled_lines_when_automatic_steps_succeed#unhandled line remains received)
Test Preparation Started (Tests\Feature\PassiveInvoiceWorkflowTest::test_update_lines_only_processes_handled_lines_when_automatic_steps_succeed#explicit no-product line is processed)
Before Test Method Called (Tests\Feature\PassiveInvoiceWorkflowTest::setUp)
Before Test Method Finished:
- Tests\Feature\PassiveInvoiceWorkflowTest::setUp
Test Prepared (Tests\Feature\PassiveInvoiceWorkflowTest::test_update_lines_only_processes_handled_lines_when_automatic_steps_succeed#explicit no-product line is processed)
Test Errored (Tests\Feature\PassiveInvoiceWorkflowTest::test_update_lines_only_processes_handled_lines_when_automatic_steps_succeed#explicit no-product line is processed)
Contesto aziendale obbligatorio.
After Test Method Called (Tests\Feature\PassiveInvoiceWorkflowTest::tearDown)
After Test Method Finished:
- Tests\Feature\PassiveInvoiceWorkflowTest::tearDown
Test Finished (Tests\Feature\PassiveInvoiceWorkflowTest::test_update_lines_only_processes_handled_lines_when_automatic_steps_succeed#explicit no-product line is processed)
Test Suite Finished (Tests\Feature\PassiveInvoiceWorkflowTest::test_update_lines_only_processes_handled_lines_when_automatic_steps_succeed, 2 tests)
Test Preparation Started (Tests\Feature\PassiveInvoiceWorkflowTest::test_update_lines_keeps_invoice_received_when_automatic_steps_fail)
Before Test Method Called (Tests\Feature\PassiveInvoiceWorkflowTest::setUp)
Before Test Method Finished:
- Tests\Feature\PassiveInvoiceWorkflowTest::setUp
Test Prepared (Tests\Feature\PassiveInvoiceWorkflowTest::test_update_lines_keeps_invoice_received_when_automatic_steps_fail)
Test Errored (Tests\Feature\PassiveInvoiceWorkflowTest::test_update_lines_keeps_invoice_received_when_automatic_steps_fail)
Contesto aziendale obbligatorio.
After Test Method Called (Tests\Feature\PassiveInvoiceWorkflowTest::tearDown)
After Test Method Finished:
- Tests\Feature\PassiveInvoiceWorkflowTest::tearDown
Test Finished (Tests\Feature\PassiveInvoiceWorkflowTest::test_update_lines_keeps_invoice_received_when_automatic_steps_fail)
After Last Test Method Called (Tests\Feature\PassiveInvoiceWorkflowTest::tearDownAfterClass)
After Last Test Method Finished:
- Tests\Feature\PassiveInvoiceWorkflowTest::tearDownAfterClass
Test Suite Finished (Tests\Feature\PassiveInvoiceWorkflowTest, 3 tests)
Test Suite Started (Tests\Feature\PasswordResetTest, 3 tests)
Test Preparation Started (Tests\Feature\PasswordResetTest::test_forgot_password_page_is_accessible_for_guests)
Before Test Method Called (Tests\Feature\PasswordResetTest::setUp)
Before Test Method Finished:
- Tests\Feature\PasswordResetTest::setUp
Test Prepared (Tests\Feature\PasswordResetTest::test_forgot_password_page_is_accessible_for_guests)
Test Failed (Tests\Feature\PasswordResetTest::test_forgot_password_page_is_accessible_for_guests)
Expected response status code [200] but received 302.
Failed asserting that 302 is identical to 200.
After Test Method Called (Tests\Feature\PasswordResetTest::tearDown)
After Test Method Finished:
- Tests\Feature\PasswordResetTest::tearDown
Test Finished (Tests\Feature\PasswordResetTest::test_forgot_password_page_is_accessible_for_guests)
Test Preparation Started (Tests\Feature\PasswordResetTest::test_reset_link_is_sent_for_existing_user)
Before Test Method Called (Tests\Feature\PasswordResetTest::setUp)
Before Test Method Finished:
- Tests\Feature\PasswordResetTest::setUp
Test Prepared (Tests\Feature\PasswordResetTest::test_reset_link_is_sent_for_existing_user)
Test Failed (Tests\Feature\PasswordResetTest::test_reset_link_is_sent_for_existing_user)
Session is missing expected key [success].
Failed asserting that false is true.
After Test Method Called (Tests\Feature\PasswordResetTest::tearDown)
After Test Method Finished:
- Tests\Feature\PasswordResetTest::tearDown
Test Finished (Tests\Feature\PasswordResetTest::test_reset_link_is_sent_for_existing_user)
Test Preparation Started (Tests\Feature\PasswordResetTest::test_user_can_reset_password_with_valid_token)
Before Test Method Called (Tests\Feature\PasswordResetTest::setUp)
Before Test Method Finished:
- Tests\Feature\PasswordResetTest::setUp
Test Prepared (Tests\Feature\PasswordResetTest::test_user_can_reset_password_with_valid_token)
Test Failed (Tests\Feature\PasswordResetTest::test_user_can_reset_password_with_valid_token)
Failed asserting that two strings are equal.
After Test Method Called (Tests\Feature\PasswordResetTest::tearDown)
After Test Method Finished:
- Tests\Feature\PasswordResetTest::tearDown
Test Finished (Tests\Feature\PasswordResetTest::test_user_can_reset_password_with_valid_token)
After Last Test Method Called (Tests\Feature\PasswordResetTest::tearDownAfterClass)
After Last Test Method Finished:
- Tests\Feature\PasswordResetTest::tearDownAfterClass
Test Suite Finished (Tests\Feature\PasswordResetTest, 3 tests)
Test Suite Started (Tests\Feature\TenantContextTest, 22 tests)
Test Suite Started (Tests\Feature\TenantContextTest::test_context_is_resolved_from_each_authenticated_account, 3 tests)
Test Preparation Started (Tests\Feature\TenantContextTest::test_context_is_resolved_from_each_authenticated_account#web)
Before Test Method Called (Tests\Feature\TenantContextTest::setUp)
Before Test Method Finished:
- Tests\Feature\TenantContextTest::setUp
Test Prepared (Tests\Feature\TenantContextTest::test_context_is_resolved_from_each_authenticated_account#web)
After Test Method Called (Tests\Feature\TenantContextTest::tearDown)
After Test Method Finished:
- Tests\Feature\TenantContextTest::tearDown
Test Passed (Tests\Feature\TenantContextTest::test_context_is_resolved_from_each_authenticated_account#web)
Test Finished (Tests\Feature\TenantContextTest::test_context_is_resolved_from_each_authenticated_account#web)
Test Preparation Started (Tests\Feature\TenantContextTest::test_context_is_resolved_from_each_authenticated_account#worker)
Before Test Method Called (Tests\Feature\TenantContextTest::setUp)
Before Test Method Finished:
- Tests\Feature\TenantContextTest::setUp
Test Prepared (Tests\Feature\TenantContextTest::test_context_is_resolved_from_each_authenticated_account#worker)
After Test Method Called (Tests\Feature\TenantContextTest::tearDown)
After Test Method Finished:
- Tests\Feature\TenantContextTest::tearDown
Test Passed (Tests\Feature\TenantContextTest::test_context_is_resolved_from_each_authenticated_account#worker)
Test Finished (Tests\Feature\TenantContextTest::test_context_is_resolved_from_each_authenticated_account#worker)
Test Preparation Started (Tests\Feature\TenantContextTest::test_context_is_resolved_from_each_authenticated_account#agent)
Before Test Method Called (Tests\Feature\TenantContextTest::setUp)
Before Test Method Finished:
- Tests\Feature\TenantContextTest::setUp
Test Prepared (Tests\Feature\TenantContextTest::test_context_is_resolved_from_each_authenticated_account#agent)
After Test Method Called (Tests\Feature\TenantContextTest::tearDown)
After Test Method Finished:
- Tests\Feature\TenantContextTest::tearDown
Test Passed (Tests\Feature\TenantContextTest::test_context_is_resolved_from_each_authenticated_account#agent)
Test Finished (Tests\Feature\TenantContextTest::test_context_is_resolved_from_each_authenticated_account#agent)
Test Suite Finished (Tests\Feature\TenantContextTest::test_context_is_resolved_from_each_authenticated_account, 3 tests)
Test Suite Started (Tests\Feature\TenantContextTest::test_business_routes_reject_missing_and_suspended_tenants_before_binding, 3 tests)
Test Preparation Started (Tests\Feature\TenantContextTest::test_business_routes_reject_missing_and_suspended_tenants_before_binding#web)
Before Test Method Called (Tests\Feature\TenantContextTest::setUp)
Before Test Method Finished:
- Tests\Feature\TenantContextTest::setUp
Test Prepared (Tests\Feature\TenantContextTest::test_business_routes_reject_missing_and_suspended_tenants_before_binding#web)
After Test Method Called (Tests\Feature\TenantContextTest::tearDown)
After Test Method Finished:
- Tests\Feature\TenantContextTest::tearDown
Test Passed (Tests\Feature\TenantContextTest::test_business_routes_reject_missing_and_suspended_tenants_before_binding#web)
Test Finished (Tests\Feature\TenantContextTest::test_business_routes_reject_missing_and_suspended_tenants_before_binding#web)
Test Preparation Started (Tests\Feature\TenantContextTest::test_business_routes_reject_missing_and_suspended_tenants_before_binding#worker)
Before Test Method Called (Tests\Feature\TenantContextTest::setUp)
Before Test Method Finished:
- Tests\Feature\TenantContextTest::setUp
Test Prepared (Tests\Feature\TenantContextTest::test_business_routes_reject_missing_and_suspended_tenants_before_binding#worker)
After Test Method Called (Tests\Feature\TenantContextTest::tearDown)
After Test Method Finished:
- Tests\Feature\TenantContextTest::tearDown
Test Passed (Tests\Feature\TenantContextTest::test_business_routes_reject_missing_and_suspended_tenants_before_binding#worker)
Test Finished (Tests\Feature\TenantContextTest::test_business_routes_reject_missing_and_suspended_tenants_before_binding#worker)
Test Preparation Started (Tests\Feature\TenantContextTest::test_business_routes_reject_missing_and_suspended_tenants_before_binding#agent)
Before Test Method Called (Tests\Feature\TenantContextTest::setUp)
Before Test Method Finished:
- Tests\Feature\TenantContextTest::setUp
Test Prepared (Tests\Feature\TenantContextTest::test_business_routes_reject_missing_and_suspended_tenants_before_binding#agent)
After Test Method Called (Tests\Feature\TenantContextTest::tearDown)
After Test Method Finished:
- Tests\Feature\TenantContextTest::tearDown
Test Passed (Tests\Feature\TenantContextTest::test_business_routes_reject_missing_and_suspended_tenants_before_binding#agent)
Test Finished (Tests\Feature\TenantContextTest::test_business_routes_reject_missing_and_suspended_tenants_before_binding#agent)
Test Suite Finished (Tests\Feature\TenantContextTest::test_business_routes_reject_missing_and_suspended_tenants_before_binding, 3 tests)
Test Preparation Started (Tests\Feature\TenantContextTest::test_home_allows_guests_but_checks_the_tenant_of_authenticated_users)
Before Test Method Called (Tests\Feature\TenantContextTest::setUp)
Before Test Method Finished:
- Tests\Feature\TenantContextTest::setUp
Test Prepared (Tests\Feature\TenantContextTest::test_home_allows_guests_but_checks_the_tenant_of_authenticated_users)
After Test Method Called (Tests\Feature\TenantContextTest::tearDown)
After Test Method Finished:
- Tests\Feature\TenantContextTest::tearDown
Test Passed (Tests\Feature\TenantContextTest::test_home_allows_guests_but_checks_the_tenant_of_authenticated_users)
Test Finished (Tests\Feature\TenantContextTest::test_home_allows_guests_but_checks_the_tenant_of_authenticated_users)
Test Preparation Started (Tests\Feature\TenantContextTest::test_another_tenant_is_not_authorized)
Before Test Method Called (Tests\Feature\TenantContextTest::setUp)
Before Test Method Finished:
- Tests\Feature\TenantContextTest::setUp
Test Prepared (Tests\Feature\TenantContextTest::test_another_tenant_is_not_authorized)
After Test Method Called (Tests\Feature\TenantContextTest::tearDown)
After Test Method Finished:
- Tests\Feature\TenantContextTest::tearDown
Test Passed (Tests\Feature\TenantContextTest::test_another_tenant_is_not_authorized)
Test Finished (Tests\Feature\TenantContextTest::test_another_tenant_is_not_authorized)
Test Preparation Started (Tests\Feature\TenantContextTest::test_suspended_tenant_is_rejected_even_if_account_has_stale_data)
Before Test Method Called (Tests\Feature\TenantContextTest::setUp)
Before Test Method Finished:
- Tests\Feature\TenantContextTest::setUp
Test Prepared (Tests\Feature\TenantContextTest::test_suspended_tenant_is_rejected_even_if_account_has_stale_data)
After Test Method Called (Tests\Feature\TenantContextTest::tearDown)
After Test Method Finished:
- Tests\Feature\TenantContextTest::tearDown
Test Passed (Tests\Feature\TenantContextTest::test_suspended_tenant_is_rejected_even_if_account_has_stale_data)
Test Finished (Tests\Feature\TenantContextTest::test_suspended_tenant_is_rejected_even_if_account_has_stale_data)
Test Preparation Started (Tests\Feature\TenantContextTest::test_account_without_tenant_is_rejected)
Before Test Method Called (Tests\Feature\TenantContextTest::setUp)
Before Test Method Finished:
- Tests\Feature\TenantContextTest::setUp
Test Prepared (Tests\Feature\TenantContextTest::test_account_without_tenant_is_rejected)
After Test Method Called (Tests\Feature\TenantContextTest::tearDown)
After Test Method Finished:
- Tests\Feature\TenantContextTest::tearDown
Test Passed (Tests\Feature\TenantContextTest::test_account_without_tenant_is_rejected)
Test Finished (Tests\Feature\TenantContextTest::test_account_without_tenant_is_rejected)
Test Preparation Started (Tests\Feature\TenantContextTest::test_unauthenticated_account_is_rejected)
Before Test Method Called (Tests\Feature\TenantContextTest::setUp)
Before Test Method Finished:
- Tests\Feature\TenantContextTest::setUp
Test Prepared (Tests\Feature\TenantContextTest::test_unauthenticated_account_is_rejected)
After Test Method Called (Tests\Feature\TenantContextTest::tearDown)
After Test Method Finished:
- Tests\Feature\TenantContextTest::tearDown
Test Passed (Tests\Feature\TenantContextTest::test_unauthenticated_account_is_rejected)
Test Finished (Tests\Feature\TenantContextTest::test_unauthenticated_account_is_rejected)
Test Preparation Started (Tests\Feature\TenantContextTest::test_unknown_guard_is_rejected)
Before Test Method Called (Tests\Feature\TenantContextTest::setUp)
Before Test Method Finished:
- Tests\Feature\TenantContextTest::setUp
Test Prepared (Tests\Feature\TenantContextTest::test_unknown_guard_is_rejected)
After Test Method Called (Tests\Feature\TenantContextTest::tearDown)
After Test Method Finished:
- Tests\Feature\TenantContextTest::tearDown
Test Passed (Tests\Feature\TenantContextTest::test_unknown_guard_is_rejected)
Test Finished (Tests\Feature\TenantContextTest::test_unknown_guard_is_rejected)
Test Preparation Started (Tests\Feature\TenantContextTest::test_current_membership_is_reloaded_from_the_database)
Before Test Method Called (Tests\Feature\TenantContextTest::setUp)
Before Test Method Finished:
- Tests\Feature\TenantContextTest::setUp
Test Prepared (Tests\Feature\TenantContextTest::test_current_membership_is_reloaded_from_the_database)
After Test Method Called (Tests\Feature\TenantContextTest::tearDown)
After Test Method Finished:
- Tests\Feature\TenantContextTest::tearDown
Test Passed (Tests\Feature\TenantContextTest::test_current_membership_is_reloaded_from_the_database)
Test Finished (Tests\Feature\TenantContextTest::test_current_membership_is_reloaded_from_the_database)
Test Preparation Started (Tests\Feature\TenantContextTest::test_inactive_portal_account_is_rejected)
Before Test Method Called (Tests\Feature\TenantContextTest::setUp)
Before Test Method Finished:
- Tests\Feature\TenantContextTest::setUp
Test Prepared (Tests\Feature\TenantContextTest::test_inactive_portal_account_is_rejected)
After Test Method Called (Tests\Feature\TenantContextTest::tearDown)
After Test Method Finished:
- Tests\Feature\TenantContextTest::tearDown
Test Passed (Tests\Feature\TenantContextTest::test_inactive_portal_account_is_rejected)
Test Finished (Tests\Feature\TenantContextTest::test_inactive_portal_account_is_rejected)
Test Preparation Started (Tests\Feature\TenantContextTest::test_context_must_be_cleared_before_switching_accounts)
Before Test Method Called (Tests\Feature\TenantContextTest::setUp)
Before Test Method Finished:
- Tests\Feature\TenantContextTest::setUp
Test Prepared (Tests\Feature\TenantContextTest::test_context_must_be_cleared_before_switching_accounts)
After Test Method Called (Tests\Feature\TenantContextTest::tearDown)
After Test Method Finished:
- Tests\Feature\TenantContextTest::tearDown
Test Passed (Tests\Feature\TenantContextTest::test_context_must_be_cleared_before_switching_accounts)
Test Finished (Tests\Feature\TenantContextTest::test_context_must_be_cleared_before_switching_accounts)
Test Preparation Started (Tests\Feature\TenantContextTest::test_middleware_resolves_before_binding_and_clears_between_requests)
Before Test Method Called (Tests\Feature\TenantContextTest::setUp)
Before Test Method Finished:
- Tests\Feature\TenantContextTest::setUp
Test Prepared (Tests\Feature\TenantContextTest::test_middleware_resolves_before_binding_and_clears_between_requests)
After Test Method Called (Tests\Feature\TenantContextTest::tearDown)
After Test Method Finished:
- Tests\Feature\TenantContextTest::tearDown
Test Passed (Tests\Feature\TenantContextTest::test_middleware_resolves_before_binding_and_clears_between_requests)
Test Finished (Tests\Feature\TenantContextTest::test_middleware_resolves_before_binding_and_clears_between_requests)
Test Preparation Started (Tests\Feature\TenantContextTest::test_middleware_clears_context_when_downstream_fails)
Before Test Method Called (Tests\Feature\TenantContextTest::setUp)
Before Test Method Finished:
- Tests\Feature\TenantContextTest::setUp
Test Prepared (Tests\Feature\TenantContextTest::test_middleware_clears_context_when_downstream_fails)
After Test Method Called (Tests\Feature\TenantContextTest::tearDown)
After Test Method Finished:
- Tests\Feature\TenantContextTest::tearDown
Test Passed (Tests\Feature\TenantContextTest::test_middleware_clears_context_when_downstream_fails)
Test Finished (Tests\Feature\TenantContextTest::test_middleware_clears_context_when_downstream_fails)
Test Preparation Started (Tests\Feature\TenantContextTest::test_test_seeder_creates_two_tenants_without_touching_existing_records)
Before Test Method Called (Tests\Feature\TenantContextTest::setUp)
Before Test Method Finished:
- Tests\Feature\TenantContextTest::setUp
Test Prepared (Tests\Feature\TenantContextTest::test_test_seeder_creates_two_tenants_without_touching_existing_records)
Test Failed (Tests\Feature\TenantContextTest::test_test_seeder_creates_two_tenants_without_touching_existing_records)
Failed asserting that 4 is identical to 3.
After Test Method Called (Tests\Feature\TenantContextTest::tearDown)
After Test Method Finished:
- Tests\Feature\TenantContextTest::tearDown
Test Finished (Tests\Feature\TenantContextTest::test_test_seeder_creates_two_tenants_without_touching_existing_records)
Test Preparation Started (Tests\Feature\TenantContextTest::test_job_context_is_isolated_and_cleared_between_jobs)
Before Test Method Called (Tests\Feature\TenantContextTest::setUp)
Before Test Method Finished:
- Tests\Feature\TenantContextTest::setUp
Test Prepared (Tests\Feature\TenantContextTest::test_job_context_is_isolated_and_cleared_between_jobs)
After Test Method Called (Tests\Feature\TenantContextTest::tearDown)
After Test Method Finished:
- Tests\Feature\TenantContextTest::tearDown
Test Passed (Tests\Feature\TenantContextTest::test_job_context_is_isolated_and_cleared_between_jobs)
Test Finished (Tests\Feature\TenantContextTest::test_job_context_is_isolated_and_cleared_between_jobs)
Test Preparation Started (Tests\Feature\TenantContextTest::test_job_context_is_cleared_after_exception)
Before Test Method Called (Tests\Feature\TenantContextTest::setUp)
Before Test Method Finished:
- Tests\Feature\TenantContextTest::setUp
Test Prepared (Tests\Feature\TenantContextTest::test_job_context_is_cleared_after_exception)
After Test Method Called (Tests\Feature\TenantContextTest::tearDown)
After Test Method Finished:
- Tests\Feature\TenantContextTest::tearDown
Test Passed (Tests\Feature\TenantContextTest::test_job_context_is_cleared_after_exception)
Test Finished (Tests\Feature\TenantContextTest::test_job_context_is_cleared_after_exception)
Test Preparation Started (Tests\Feature\TenantContextTest::test_job_for_suspended_tenant_does_not_run)
Before Test Method Called (Tests\Feature\TenantContextTest::setUp)
Before Test Method Finished:
- Tests\Feature\TenantContextTest::setUp
Test Prepared (Tests\Feature\TenantContextTest::test_job_for_suspended_tenant_does_not_run)
After Test Method Called (Tests\Feature\TenantContextTest::tearDown)
After Test Method Finished:
- Tests\Feature\TenantContextTest::tearDown
Test Passed (Tests\Feature\TenantContextTest::test_job_for_suspended_tenant_does_not_run)
Test Finished (Tests\Feature\TenantContextTest::test_job_for_suspended_tenant_does_not_run)
Test Preparation Started (Tests\Feature\TenantContextTest::test_job_for_missing_tenant_does_not_run)
Before Test Method Called (Tests\Feature\TenantContextTest::setUp)
Before Test Method Finished:
- Tests\Feature\TenantContextTest::setUp
Test Prepared (Tests\Feature\TenantContextTest::test_job_for_missing_tenant_does_not_run)
After Test Method Called (Tests\Feature\TenantContextTest::tearDown)
After Test Method Finished:
- Tests\Feature\TenantContextTest::tearDown
Test Passed (Tests\Feature\TenantContextTest::test_job_for_missing_tenant_does_not_run)
Test Finished (Tests\Feature\TenantContextTest::test_job_for_missing_tenant_does_not_run)
After Last Test Method Called (Tests\Feature\TenantContextTest::tearDownAfterClass)
After Last Test Method Finished:
- Tests\Feature\TenantContextTest::tearDownAfterClass
Test Suite Finished (Tests\Feature\TenantContextTest, 22 tests)
Test Suite Finished (Feature, 35 tests)
Test Suite Finished (/home/giovanni/progetti/gestiolab-tenant/phpunit.xml, 47 tests)
Test Runner Execution Finished
Test Runner Finished
PHPUnit Finished (Shell Exit Code: 2)


giovanni@laravelubuntu:~/progetti/gestiolab-tenant$ ./vendor/bin/phpunit
PHPUnit 11.5.51 by Sebastian Bergmann and contributors.

Runtime:       PHP 8.4.5
Configuration: /home/giovanni/progetti/gestiolab-tenant/phpunit.xml

EEEEEEEEE.............EEE.......................EEE............  63 / 144 ( 43%)
............F..........EEEEEFFF...........................F.... 126 / 144 ( 87%)
..................                                              144 / 144 (100%)

Time: 01:18.817, Memory: 82.50 MB

There were 20 errors:

1) Tests\Unit\AccountingServiceReceivedInvoiceStatusTest::test_sync_received_invoice_archive_status_archives_fully_paid_invoice
Illuminate\Auth\Access\AuthorizationException: Contesto aziendale obbligatorio.

/home/giovanni/progetti/gestiolab-tenant/app/Models/Concerns/BelongsToTenant.php:30
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:492
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:319
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:299
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:259
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Concerns/HasEvents.php:224
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1384
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1240
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php:1219
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Support/helpers.php:388
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php:1218
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Support/Traits/ForwardsCalls.php:23
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:2540
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:2556
/home/giovanni/progetti/gestiolab-tenant/tests/Unit/AccountingServiceReceivedInvoiceStatusTest.php:17

2) Tests\Unit\AccountingServiceReceivedInvoiceStatusTest::test_sync_received_invoice_archive_status_does_not_archive_with_open_balance
Illuminate\Auth\Access\AuthorizationException: Contesto aziendale obbligatorio.

/home/giovanni/progetti/gestiolab-tenant/app/Models/Concerns/BelongsToTenant.php:30
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:492
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:319
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:299
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:259
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Concerns/HasEvents.php:224
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1384
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1240
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php:1219
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Support/helpers.php:388
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php:1218
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Support/Traits/ForwardsCalls.php:23
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:2540
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:2556
/home/giovanni/progetti/gestiolab-tenant/tests/Unit/AccountingServiceReceivedInvoiceStatusTest.php:53

3) Tests\Unit\AccountingServiceTest::test_register_prima_nota_from_invoice_creates_balanced_double_entry
Illuminate\Auth\Access\AuthorizationException: Contesto aziendale obbligatorio.

/home/giovanni/progetti/gestiolab-tenant/app/Models/CompanySetting.php:150
/home/giovanni/progetti/gestiolab-tenant/database/seeders/DbV1AccountingSeeder.php:16
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php:36
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/Util.php:43
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php:96
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php:35
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/Container.php:799
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Seeder.php:184
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Seeder.php:193
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Console/Seeds/SeedCommand.php:71
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Concerns/GuardsAttributes.php:157
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Console/Seeds/SeedCommand.php:70
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php:36
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/Util.php:43
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php:96
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php:35
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/Container.php:799
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Console/Command.php:211
/home/giovanni/progetti/gestiolab-tenant/vendor/symfony/console/Command/Command.php:341
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Console/Command.php:180
/home/giovanni/progetti/gestiolab-tenant/vendor/symfony/console/Application.php:1102
/home/giovanni/progetti/gestiolab-tenant/vendor/symfony/console/Application.php:356
/home/giovanni/progetti/gestiolab-tenant/vendor/symfony/console/Application.php:195
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Console/Application.php:165
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Foundation/Console/Kernel.php:447
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Testing/PendingCommand.php:451
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Testing/PendingCommand.php:675
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Foundation/Testing/Concerns/InteractsWithConsole.php:87
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Foundation/Testing/Concerns/InteractsWithDatabase.php:362
/home/giovanni/progetti/gestiolab-tenant/tests/Unit/AccountingServiceTest.php:29

4) Tests\Unit\AccountingServiceTest::test_register_prima_nota_from_received_invoice_creates_balanced_double_entry
Illuminate\Auth\Access\AuthorizationException: Contesto aziendale obbligatorio.

/home/giovanni/progetti/gestiolab-tenant/app/Models/CompanySetting.php:150
/home/giovanni/progetti/gestiolab-tenant/database/seeders/DbV1AccountingSeeder.php:16
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php:36
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/Util.php:43
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php:96
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php:35
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/Container.php:799
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Seeder.php:184
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Seeder.php:193
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Console/Seeds/SeedCommand.php:71
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Concerns/GuardsAttributes.php:157
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Console/Seeds/SeedCommand.php:70
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php:36
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/Util.php:43
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php:96
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php:35
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/Container.php:799
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Console/Command.php:211
/home/giovanni/progetti/gestiolab-tenant/vendor/symfony/console/Command/Command.php:341
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Console/Command.php:180
/home/giovanni/progetti/gestiolab-tenant/vendor/symfony/console/Application.php:1102
/home/giovanni/progetti/gestiolab-tenant/vendor/symfony/console/Application.php:356
/home/giovanni/progetti/gestiolab-tenant/vendor/symfony/console/Application.php:195
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Console/Application.php:165
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Foundation/Console/Kernel.php:447
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Testing/PendingCommand.php:451
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Testing/PendingCommand.php:675
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Foundation/Testing/Concerns/InteractsWithConsole.php:87
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Foundation/Testing/Concerns/InteractsWithDatabase.php:362
/home/giovanni/progetti/gestiolab-tenant/tests/Unit/AccountingServiceTest.php:98

5) Tests\Unit\AccountingServiceTest::test_register_prima_nota_from_received_invoice_keeps_double_entry_even_in_simplified_mode
Illuminate\Auth\Access\AuthorizationException: Contesto aziendale obbligatorio.

/home/giovanni/progetti/gestiolab-tenant/app/Models/CompanySetting.php:150
/home/giovanni/progetti/gestiolab-tenant/database/seeders/DbV1AccountingSeeder.php:16
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php:36
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/Util.php:43
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php:96
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php:35
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/Container.php:799
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Seeder.php:184
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Seeder.php:193
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Console/Seeds/SeedCommand.php:71
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Concerns/GuardsAttributes.php:157
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Console/Seeds/SeedCommand.php:70
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php:36
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/Util.php:43
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php:96
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php:35
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/Container.php:799
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Console/Command.php:211
/home/giovanni/progetti/gestiolab-tenant/vendor/symfony/console/Command/Command.php:341
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Console/Command.php:180
/home/giovanni/progetti/gestiolab-tenant/vendor/symfony/console/Application.php:1102
/home/giovanni/progetti/gestiolab-tenant/vendor/symfony/console/Application.php:356
/home/giovanni/progetti/gestiolab-tenant/vendor/symfony/console/Application.php:195
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Console/Application.php:165
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Foundation/Console/Kernel.php:447
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Testing/PendingCommand.php:451
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Testing/PendingCommand.php:675
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Foundation/Testing/Concerns/InteractsWithConsole.php:87
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Foundation/Testing/Concerns/InteractsWithDatabase.php:362
/home/giovanni/progetti/gestiolab-tenant/tests/Unit/AccountingServiceTest.php:158

6) Tests\Unit\AccountingServiceTest::test_register_prima_nota_from_invoice_supports_split_payment
Illuminate\Auth\Access\AuthorizationException: Contesto aziendale obbligatorio.

/home/giovanni/progetti/gestiolab-tenant/app/Models/CompanySetting.php:150
/home/giovanni/progetti/gestiolab-tenant/database/seeders/DbV1AccountingSeeder.php:16
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php:36
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/Util.php:43
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php:96
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php:35
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/Container.php:799
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Seeder.php:184
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Seeder.php:193
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Console/Seeds/SeedCommand.php:71
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Concerns/GuardsAttributes.php:157
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Console/Seeds/SeedCommand.php:70
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php:36
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/Util.php:43
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php:96
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php:35
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/Container.php:799
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Console/Command.php:211
/home/giovanni/progetti/gestiolab-tenant/vendor/symfony/console/Command/Command.php:341
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Console/Command.php:180
/home/giovanni/progetti/gestiolab-tenant/vendor/symfony/console/Application.php:1102
/home/giovanni/progetti/gestiolab-tenant/vendor/symfony/console/Application.php:356
/home/giovanni/progetti/gestiolab-tenant/vendor/symfony/console/Application.php:195
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Console/Application.php:165
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Foundation/Console/Kernel.php:447
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Testing/PendingCommand.php:451
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Testing/PendingCommand.php:675
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Foundation/Testing/Concerns/InteractsWithConsole.php:87
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Foundation/Testing/Concerns/InteractsWithDatabase.php:362
/home/giovanni/progetti/gestiolab-tenant/tests/Unit/AccountingServiceTest.php:204

7) Tests\Unit\AccountingServiceTest::test_register_prima_nota_from_received_invoice_supports_reverse_charge_with_partial_deductibility
Illuminate\Auth\Access\AuthorizationException: Contesto aziendale obbligatorio.

/home/giovanni/progetti/gestiolab-tenant/app/Models/CompanySetting.php:150
/home/giovanni/progetti/gestiolab-tenant/database/seeders/DbV1AccountingSeeder.php:16
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php:36
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/Util.php:43
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php:96
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php:35
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/Container.php:799
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Seeder.php:184
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Seeder.php:193
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Console/Seeds/SeedCommand.php:71
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Concerns/GuardsAttributes.php:157
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Console/Seeds/SeedCommand.php:70
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php:36
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/Util.php:43
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php:96
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/BoundMethod.php:35
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Container/Container.php:799
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Console/Command.php:211
/home/giovanni/progetti/gestiolab-tenant/vendor/symfony/console/Command/Command.php:341
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Console/Command.php:180
/home/giovanni/progetti/gestiolab-tenant/vendor/symfony/console/Application.php:1102
/home/giovanni/progetti/gestiolab-tenant/vendor/symfony/console/Application.php:356
/home/giovanni/progetti/gestiolab-tenant/vendor/symfony/console/Application.php:195
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Console/Application.php:165
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Foundation/Console/Kernel.php:447
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Testing/PendingCommand.php:451
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Testing/PendingCommand.php:675
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Foundation/Testing/Concerns/InteractsWithConsole.php:87
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Foundation/Testing/Concerns/InteractsWithDatabase.php:362
/home/giovanni/progetti/gestiolab-tenant/tests/Unit/AccountingServiceTest.php:288

8) Tests\Unit\AgendaServiceRecurrenceTest::test_it_creates_the_next_recurring_item_when_completed
Illuminate\Auth\Access\AuthorizationException: Contesto aziendale obbligatorio.

/home/giovanni/progetti/gestiolab-tenant/app/Models/Concerns/BelongsToTenant.php:30
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:492
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:319
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:299
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:259
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Concerns/HasEvents.php:224
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1384
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1240
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php:1219
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Support/helpers.php:388
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php:1218
/home/giovanni/progetti/gestiolab-tenant/tests/Unit/AgendaServiceRecurrenceTest.php:16

9) Tests\Unit\AgendaServiceRecurrenceTest::test_it_does_not_create_duplicate_recurring_items_for_the_same_source
Illuminate\Auth\Access\AuthorizationException: Contesto aziendale obbligatorio.

/home/giovanni/progetti/gestiolab-tenant/app/Models/Concerns/BelongsToTenant.php:30
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:492
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:319
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:299
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:259
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Concerns/HasEvents.php:224
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1384
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1240
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php:1219
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Support/helpers.php:388
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php:1218
/home/giovanni/progetti/gestiolab-tenant/tests/Unit/AgendaServiceRecurrenceTest.php:44

10) Tests\Unit\PassiveInvoiceReopenTest::test_reopen_received_invoice_reverts_inventory_and_resets_classification
Illuminate\Auth\Access\AuthorizationException: Contesto aziendale obbligatorio.

/home/giovanni/progetti/gestiolab-tenant/app/Models/Concerns/BelongsToTenant.php:30
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:492
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:319
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:299
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:259
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Concerns/HasEvents.php:224
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1384
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1240
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php:1219
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Support/helpers.php:388
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php:1218
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Support/Traits/ForwardsCalls.php:23
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:2540
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:2556
/home/giovanni/progetti/gestiolab-tenant/tests/Unit/PassiveInvoiceReopenTest.php:22

11) Tests\Unit\PassiveInvoiceReopenTest::test_reopen_received_invoice_is_blocked_when_stock_would_go_negative
Illuminate\Auth\Access\AuthorizationException: Contesto aziendale obbligatorio.

/home/giovanni/progetti/gestiolab-tenant/app/Models/Concerns/BelongsToTenant.php:30
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:492
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:319
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:299
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:259
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Concerns/HasEvents.php:224
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1384
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1240
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php:1219
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Support/helpers.php:388
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php:1218
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Support/Traits/ForwardsCalls.php:23
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:2540
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:2556
/home/giovanni/progetti/gestiolab-tenant/tests/Unit/PassiveInvoiceReopenTest.php:115

12) Tests\Unit\PassiveInvoiceReopenTest::test_reopen_received_invoice_removes_payments_and_payment_entries
Illuminate\Auth\Access\AuthorizationException: Contesto aziendale obbligatorio.

/home/giovanni/progetti/gestiolab-tenant/app/Models/Concerns/BelongsToTenant.php:30
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:492
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:319
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:299
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:259
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Concerns/HasEvents.php:224
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1384
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1240
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php:1219
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Support/helpers.php:388
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php:1218
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Support/Traits/ForwardsCalls.php:23
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:2540
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:2556
/home/giovanni/progetti/gestiolab-tenant/tests/Unit/PassiveInvoiceReopenTest.php:171

13) Tests\Feature\AgendaItemPermissionsTest::test_agent_can_manage_only_owned_or_specifically_assigned_items
Illuminate\Auth\Access\AuthorizationException: Contesto aziendale obbligatorio.

/home/giovanni/progetti/gestiolab-tenant/app/Models/Concerns/BelongsToTenant.php:30
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:492
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:319
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:299
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:259
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Concerns/HasEvents.php:224
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1384
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1240
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Factories/Factory.php:370
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Collections/Traits/EnumeratesValues.php:275
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Factories/Factory.php:365
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Factories/Factory.php:321
/home/giovanni/progetti/gestiolab-tenant/tests/Feature/AgendaItemPermissionsTest.php:144
/home/giovanni/progetti/gestiolab-tenant/tests/Feature/AgendaItemPermissionsTest.php:25

14) Tests\Feature\AgendaItemPermissionsTest::test_worker_can_manage_only_owned_or_specifically_assigned_items
Illuminate\Auth\Access\AuthorizationException: Contesto aziendale obbligatorio.

/home/giovanni/progetti/gestiolab-tenant/app/Models/Concerns/BelongsToTenant.php:30
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:492
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:319
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:299
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:259
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Concerns/HasEvents.php:224
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1384
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1240
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Factories/Factory.php:370
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Collections/Traits/EnumeratesValues.php:275
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Factories/Factory.php:365
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Factories/Factory.php:321
/home/giovanni/progetti/gestiolab-tenant/tests/Feature/AgendaItemPermissionsTest.php:144
/home/giovanni/progetti/gestiolab-tenant/tests/Feature/AgendaItemPermissionsTest.php:58

15) Tests\Feature\AgendaItemPermissionsTest::test_reminder_recipients_include_admins_and_specific_assignee
Illuminate\Auth\Access\AuthorizationException: Contesto aziendale obbligatorio.

/home/giovanni/progetti/gestiolab-tenant/app/Models/Concerns/BelongsToTenant.php:30
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:492
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:319
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:299
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:259
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Concerns/HasEvents.php:224
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1384
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1240
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Factories/Factory.php:370
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Collections/Traits/EnumeratesValues.php:275
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Factories/Factory.php:365
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Factories/Factory.php:321
/home/giovanni/progetti/gestiolab-tenant/tests/Feature/AgendaItemPermissionsTest.php:144
/home/giovanni/progetti/gestiolab-tenant/tests/Feature/AgendaItemPermissionsTest.php:95

16) Tests\Feature\PassiveInvoiceReopenAuditTest::test_reopen_writes_audit_log_on_success
Illuminate\Auth\Access\AuthorizationException: Contesto aziendale obbligatorio.

/home/giovanni/progetti/gestiolab-tenant/app/Models/Concerns/BelongsToTenant.php:30
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:492
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:319
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:299
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:259
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Concerns/HasEvents.php:224
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1384
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1240
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php:1219
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Support/helpers.php:388
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php:1218
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Support/Traits/ForwardsCalls.php:23
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:2540
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:2556
/home/giovanni/progetti/gestiolab-tenant/tests/Feature/PassiveInvoiceReopenAuditTest.php:21

17) Tests\Feature\PassiveInvoiceReopenAuditTest::test_reopen_writes_audit_log_on_failure
Illuminate\Auth\Access\AuthorizationException: Contesto aziendale obbligatorio.

/home/giovanni/progetti/gestiolab-tenant/app/Models/Concerns/BelongsToTenant.php:30
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:492
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:319
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:299
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:259
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Concerns/HasEvents.php:224
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1384
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1240
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php:1219
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Support/helpers.php:388
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php:1218
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Support/Traits/ForwardsCalls.php:23
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:2540
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:2556
/home/giovanni/progetti/gestiolab-tenant/tests/Feature/PassiveInvoiceReopenAuditTest.php:84

18) Tests\Feature\PassiveInvoiceWorkflowTest::test_update_lines_only_processes_handled_lines_when_automatic_steps_succeed with data set "unhandled line remains received" (null, 'received', false)
Illuminate\Auth\Access\AuthorizationException: Contesto aziendale obbligatorio.

/home/giovanni/progetti/gestiolab-tenant/app/Models/Concerns/BelongsToTenant.php:30
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:492
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:319
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:299
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:259
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Concerns/HasEvents.php:224
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1384
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1240
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php:1219
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Support/helpers.php:388
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php:1218
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Support/Traits/ForwardsCalls.php:23
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:2540
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:2556
/home/giovanni/progetti/gestiolab-tenant/tests/Feature/PassiveInvoiceWorkflowTest.php:28

19) Tests\Feature\PassiveInvoiceWorkflowTest::test_update_lines_only_processes_handled_lines_when_automatic_steps_succeed with data set "explicit no-product line is processed" ('__none__', 'processed', true)
Illuminate\Auth\Access\AuthorizationException: Contesto aziendale obbligatorio.

/home/giovanni/progetti/gestiolab-tenant/app/Models/Concerns/BelongsToTenant.php:30
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:492
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:319
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:299
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:259
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Concerns/HasEvents.php:224
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1384
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1240
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php:1219
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Support/helpers.php:388
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php:1218
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Support/Traits/ForwardsCalls.php:23
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:2540
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:2556
/home/giovanni/progetti/gestiolab-tenant/tests/Feature/PassiveInvoiceWorkflowTest.php:28

20) Tests\Feature\PassiveInvoiceWorkflowTest::test_update_lines_keeps_invoice_received_when_automatic_steps_fail
Illuminate\Auth\Access\AuthorizationException: Contesto aziendale obbligatorio.

/home/giovanni/progetti/gestiolab-tenant/app/Models/Concerns/BelongsToTenant.php:30
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:492
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:319
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:299
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Events/Dispatcher.php:259
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Concerns/HasEvents.php:224
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1384
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1240
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php:1219
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Support/helpers.php:388
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php:1218
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Support/Traits/ForwardsCalls.php:23
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:2540
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:2556
/home/giovanni/progetti/gestiolab-tenant/tests/Feature/PassiveInvoiceWorkflowTest.php:99

--

There were 5 failures:

1) Tests\Feature\HomeRedirectTest::test_home_redirects_to_login_for_guests
Expected response status code [201, 301, 302, 303, 307, 308] but received 200.
Failed asserting that false is true.

/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Testing/TestResponseAssert.php:45
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Testing/TestResponse.php:199
/home/giovanni/progetti/gestiolab-tenant/tests/Feature/HomeRedirectTest.php:11

2) Tests\Feature\PasswordResetTest::test_forgot_password_page_is_accessible_for_guests
Expected response status code [200] but received 302.
Failed asserting that 302 is identical to 200.

/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Testing/TestResponseAssert.php:45
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Testing/TestResponse.php:174
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Testing/Concerns/AssertsStatusCodes.php:16
/home/giovanni/progetti/gestiolab-tenant/tests/Feature/PasswordResetTest.php:21

3) Tests\Feature\PasswordResetTest::test_reset_link_is_sent_for_existing_user
Session is missing expected key [success].
Failed asserting that false is true.

/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Testing/TestResponseAssert.php:45
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Testing/TestResponse.php:1540
/home/giovanni/progetti/gestiolab-tenant/tests/Feature/PasswordResetTest.php:35

4) Tests\Feature\PasswordResetTest::test_user_can_reset_password_with_valid_token
Failed asserting that two strings are equal.
--- Expected
+++ Actual
@@ @@
-'http://localhost/login'
+'http://localhost/dashboard'

/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Testing/TestResponseAssert.php:45
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Testing/TestResponse.php:431
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Testing/TestResponse.php:205
/home/giovanni/progetti/gestiolab-tenant/tests/Feature/PasswordResetTest.php:53

5) Tests\Feature\TenantContextTest::test_test_seeder_creates_two_tenants_without_touching_existing_records
Failed asserting that 5 is identical to 3.

/home/giovanni/progetti/gestiolab-tenant/tests/Feature/TenantContextTest.php:212

ERRORS!
Tests: 144, Assertions: 557, Errors: 20, Failures: 5.


giovanni@laravelubuntu:~/progetti/gestiolab-tenant$ ./vendor/bin/phpunit --filter='AccountingService|AgendaServiceRecurrenceTest|PassiveInvoiceReopenTest|AgendaItemPermissionsTest|PassiveInvoiceReopenAuditTest|PassiveInvoiceWorkflowTest|HomeRedirectTest|PasswordResetTest|TenantContextTest'
PHPUnit 11.5.51 by Sebastian Bergmann and contributors.

Runtime:       PHP 8.4.5
Configuration: /home/giovanni/progetti/gestiolab-tenant/phpunit.xml

................F.....FFF......................                   47 / 47 (100%)

Time: 01:07.050, Memory: 68.50 MB

There were 4 failures:

1) Tests\Feature\HomeRedirectTest::test_home_redirects_to_login_for_guests
Expected response status code [201, 301, 302, 303, 307, 308] but received 503.
Failed asserting that false is true.

/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Testing/TestResponseAssert.php:45
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Testing/TestResponse.php:199
/home/giovanni/progetti/gestiolab-tenant/tests/Feature/HomeRedirectTest.php:11

2) Tests\Feature\PasswordResetTest::test_forgot_password_page_is_accessible_for_guests
Expected response status code [200] but received 503.
Failed asserting that 503 is identical to 200.

/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Testing/TestResponseAssert.php:45
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Testing/TestResponse.php:174
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Testing/Concerns/AssertsStatusCodes.php:16
/home/giovanni/progetti/gestiolab-tenant/tests/Feature/PasswordResetTest.php:21

3) Tests\Feature\PasswordResetTest::test_reset_link_is_sent_for_existing_user
Session is missing expected key [success].
Failed asserting that false is true.

/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Testing/TestResponseAssert.php:45
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Testing/TestResponse.php:1540
/home/giovanni/progetti/gestiolab-tenant/tests/Feature/PasswordResetTest.php:35

4) Tests\Feature\PasswordResetTest::test_user_can_reset_password_with_valid_token
Expected response status code [201, 301, 302, 303, 307, 308] but received 503.
Failed asserting that false is true.

/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Testing/TestResponseAssert.php:45
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Testing/TestResponse.php:199
/home/giovanni/progetti/gestiolab-tenant/tests/Feature/PasswordResetTest.php:53




FAILURES!
Tests: 47, Assertions: 183, Failures: 4.



giovanni@laravelubuntu:~/progetti/gestiolab-tenant$ ./vendor/bin/phpunit --filter='AccountingService|AgendaServiceRecurrenceTest|PassiveInvoiceReopenTest|AgendaItemPermissionsTest|PassiveInvoiceReopenAuditTest|PassiveInvoiceWorkflowTest|HomeRedirectTest|PasswordResetTest|TenantContextTest'
PHPUnit 11.5.51 by Sebastian Bergmann and contributors.

Runtime:       PHP 8.4.5
Configuration: /home/giovanni/progetti/gestiolab-tenant/phpunit.xml

...............................................                   47 / 47 (100%)

Time: 01:07.831, Memory: 68.50 MB

OK (47 tests, 189 assertions)
giovanni@laravelubuntu:~/progetti/gestiolab-tenant$ ./vendor/bin/phpunit
PHPUnit 11.5.51 by Sebastian Bergmann and contributors.

Runtime:       PHP 8.4.5
Configuration: /home/giovanni/progetti/gestiolab-tenant/phpunit.xml

...............................................................  63 / 144 ( 43%)
............................................................... 126 / 144 ( 87%)
..................                                              144 / 144 (100%)

Time: 01:22.485, Memory: 82.50 MB

OK (144 tests, 695 assertions)



//22:15 2 dic
vendor/bin/phpunit --stop-on-error --stop-on-failure
PHPUnit 11.5.51 by Sebastian Bergmann and contributors.

Runtime:       PHP 8.4.5
Configuration: /home/giovanni/progetti/gestiolab-tenant/phpunit.xml

............................................E

Time: 02:47.115, Memory: 68.50 MB

There was 1 error:

1) Tests\Feature\AdvanceInvoiceFeatureTest::test_xml_generation_uses_td02_for_advance_and_references_advances_for_final
Illuminate\Database\QueryException: SQLSTATE[HY000]: General error: 1364 Field 'tenant_id' doesn't have a default value (Connection: mysql, Host: 127.0.0.1, Port: 3306, Database: laravel_gestiolab_tenant_test, SQL: insert into `company_addresses` (`company_setting_id`, `type`, `label`, `address`, `address_line_2`, `city`, `province`, `postal_code`, `country`, `phone`, `email`, `is_default`, `is_active`, `notes`, `updated_at`, `created_at`) values (9, legal, Sede Legale, 540 Graham Plains Apt. 583, ?, Wizamouth, TO, 51933-7969, IT, ?, ?, 1, 1, Aliquam est voluptas error qui., 2026-12-02 21:14:31, 2026-12-02 21:14:31))

/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Connection.php:838
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Connection.php:794
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/MySqlConnection.php:42
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Query/Processors/MySqlProcessor.php:35
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Query/Builder.php:4054
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php:2235
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1436
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1401
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1240
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Factories/Factory.php:370
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Collections/Traits/EnumeratesValues.php:275
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Factories/Factory.php:365
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Factories/Factory.php:321
/home/giovanni/progetti/gestiolab-tenant/tests/Feature/AdvanceInvoiceFeatureTest.php:140

Caused by
PDOException: SQLSTATE[HY000]: General error: 1364 Field 'tenant_id' doesn't have a default value

/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/MySqlConnection.php:53
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Connection.php:827
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Connection.php:794
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/MySqlConnection.php:42
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Query/Processors/MySqlProcessor.php:35
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Query/Builder.php:4054
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php:2235
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1436
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1401
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php:1240
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Factories/Factory.php:370
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Collections/Traits/EnumeratesValues.php:275
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Factories/Factory.php:365
/home/giovanni/progetti/gestiolab-tenant/vendor/laravel/framework/src/Illuminate/Database/Eloquent/Factories/Factory.php:321
/home/giovanni/progetti/gestiolab-tenant/tests/Feature/AdvanceInvoiceFeatureTest.php:140

ERRORS!
Tests: 45, Assertions: 187, Errors: 1.

