@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1><i class="bi bi-pencil me-2"></i>{{ $company->company_name ? 'Modifica Dati Aziendali' : 'Configura Dati Aziendali' }}</h1>
        <a href="{{ route('company.index') }}" class="btn btn-secondary">
            <i class="bi bi-arrow-left"></i> Torna Indietro
        </a>
    </div>

    <form action="{{ route('company.update') }}" method="POST" enctype="multipart/form-data">
        @csrf
        @method('PUT')

        <!-- Dati Anagrafici -->
        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="bi bi-building me-2"></i>Dati Anagrafici</h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="company_name" class="form-label">Ragione Sociale <span class="text-danger">*</span></label>
                            <input type="text" class="form-control @error('company_name') is-invalid @enderror"
                                   id="company_name" name="company_name"
                                   value="{{ old('company_name', $company->company_name) }}" required>
                            @error('company_name')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="legal_form" class="form-label">Forma Giuridica</label>
                            <select class="form-select @error('legal_form') is-invalid @enderror"
                                    id="legal_form" name="legal_form">
                                <option value="">Seleziona...</option>
                                <option value="SRL" {{ old('legal_form', $company->legal_form) == 'SRL' ? 'selected' : '' }}>SRL</option>
                                <option value="SPA" {{ old('legal_form', $company->legal_form) == 'SPA' ? 'selected' : '' }}>SPA</option>
                                <option value="SNC" {{ old('legal_form', $company->legal_form) == 'SNC' ? 'selected' : '' }}>SNC</option>
                                <option value="SAS" {{ old('legal_form', $company->legal_form) == 'SAS' ? 'selected' : '' }}>SAS</option>
                                <option value="SS" {{ old('legal_form', $company->legal_form) == 'SS' ? 'selected' : '' }}>SS</option>
                                <option value="Ditta Individuale" {{ old('legal_form', $company->legal_form) == 'Ditta Individuale' ? 'selected' : '' }}>Ditta Individuale</option>
                            </select>
                            @error('legal_form')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="vat_number" class="form-label">Partita IVA</label>
                            <input type="text" class="form-control @error('vat_number') is-invalid @enderror"
                                   id="vat_number" name="vat_number"
                                   value="{{ old('vat_number', $company->vat_number) }}"
                                   placeholder="IT12345678901">
                            @error('vat_number')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="tax_code" class="form-label">Codice Fiscale</label>
                            <input type="text" class="form-control @error('tax_code') is-invalid @enderror"
                                   id="tax_code" name="tax_code"
                                   value="{{ old('tax_code', $company->tax_code) }}">
                            @error('tax_code')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="tax_regime" class="form-label">Regime Fiscale</label>
                            <select class="form-select @error('tax_regime') is-invalid @enderror"
                                    id="tax_regime" name="tax_regime">
                                <option value="">Seleziona...</option>
                                @foreach($taxRegimeOptions as $code => $option)
                                    <option value="{{ $code }}" {{ old('tax_regime', $company->tax_regime) == $code ? 'selected' : '' }}>
                                        {{ $code }} - {{ $option['label'] }} ({{ $option['accounting_view'] }})
                                    </option>
                                @endforeach
                            </select>
                            @error('tax_regime')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="logo" class="form-label">Logo Aziendale</label>
                            @php($logoPath = \App\Services\TenantCompanyLogo::diskPath($company->logo_path))
                            @if($logoPath)
                                <div class="mb-2">
                                    <img src="{{ route('company.logo', ['filename' => \App\Services\TenantCompanyLogo::routeFile($logoPath)]) }}" alt="Logo Azienda" style="max-height: 80px; max-width: 100%; border: 1px solid #dee2e6; border-radius: 4px; padding: 4px;">
                                </div>
                            @elseif($company->logo_path)
                                <div class="alert alert-warning">Il logo precedente non è più utilizzabile: carica il logo dell'azienda.</div>
                            @endif
                            <input type="file" class="form-control @error('logo') is-invalid @enderror"
                                   id="logo" name="logo" accept="image/*">
                            @if($company->logo_path)
                                @if($logoPath)<small class="text-muted d-block mt-1">Logo attuale: {{ basename($logoPath) }}</small>@endif
                                <div class="form-check mt-1">
                                    <input type="checkbox" class="form-check-input" id="remove_logo" name="remove_logo" value="1">
                                    <label class="form-check-label text-danger" for="remove_logo">Rimuovi logo attuale</label>
                                </div>
                            @endif
                            @error('logo')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                    @if(app(\App\Services\TenantFeatures::class)->enabled('accounting'))
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="regime_contabile" class="form-label">Regime Contabile</label>
                                <select class="form-select @error('regime_contabile') is-invalid @enderror"
                                        id="regime_contabile" name="regime_contabile">
                                    <option value="">Default (da configurazione)</option>
                                    <option value="semplificata" {{ old('regime_contabile', $company->regime_contabile) == 'semplificata' ? 'selected' : '' }}>Semplificata (cassa)</option>
                                    <option value="ordinaria" {{ old('regime_contabile', $company->regime_contabile) == 'ordinaria' ? 'selected' : '' }}>Ordinaria (competenza + partita doppia)</option>
                                </select>
                                <small class="text-muted">La prima nota e la partita doppia vengono sempre generate. Se imposti semplificata, le scritture restano interne e vengono nascoste nell'interfaccia.</small>
                                @error('regime_contabile')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <!-- Contatti -->
        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="bi bi-telephone me-2"></i>Contatti</h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="phone" class="form-label">Telefono</label>
                            <input type="text" class="form-control @error('phone') is-invalid @enderror"
                                   id="phone" name="phone"
                                   value="{{ old('phone', $company->phone) }}"
                                   placeholder="+39 02 1234567">
                            @error('phone')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="mobile" class="form-label">Cellulare</label>
                            <input type="text" class="form-control @error('mobile') is-invalid @enderror"
                                   id="mobile" name="mobile"
                                   value="{{ old('mobile', $company->mobile) }}"
                                   placeholder="+39 333 1234567">
                            @error('mobile')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="email" class="form-label">Email</label>
                            <input type="email" class="form-control @error('email') is-invalid @enderror"
                                   id="email" name="email"
                                   value="{{ old('email', $company->email) }}"
                                   placeholder="info@azienda.it">
                            @error('email')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="pec" class="form-label">PEC</label>
                            <input type="email" class="form-control @error('pec') is-invalid @enderror"
                                   id="pec" name="pec"
                                   value="{{ old('pec', $company->pec) }}"
                                   placeholder="azienda@pec.it">
                            @error('pec')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="website" class="form-label">Sito Web</label>
                    <input type="url" class="form-control @error('website') is-invalid @enderror"
                           id="website" name="website"
                           value="{{ old('website', $company->website) }}"
                           placeholder="https://www.azienda.it">
                    @error('website')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </div>

        <!-- Fatturazione Elettronica -->
        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="bi bi-file-earmark-text me-2"></i>Fatturazione Elettronica</h5>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <label for="sdi_code" class="form-label">Codice SDI (7 caratteri)</label>
                    <input type="text" class="form-control @error('sdi_code') is-invalid @enderror"
                           id="sdi_code" name="sdi_code"
                           value="{{ old('sdi_code', $company->sdi_code) }}"
                           maxlength="7" placeholder="ABCDEFG">
                    <small class="text-muted">Codice destinatario per la fatturazione elettronica (7 caratteri)</small>
                    @error('sdi_code')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </div>

        <!-- Dati REA -->
        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="bi bi-bank me-2"></i>Dati REA e Capitale Sociale</h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="rea_office" class="form-label">Ufficio REA</label>
                            <input type="text" class="form-control @error('rea_office') is-invalid @enderror"
                                   id="rea_office" name="rea_office"
                                   value="{{ old('rea_office', $company->rea_office) }}"
                                   maxlength="2" placeholder="MI">
                            @error('rea_office')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="rea_number" class="form-label">Numero REA</label>
                            <input type="text" class="form-control @error('rea_number') is-invalid @enderror"
                                   id="rea_number" name="rea_number"
                                   value="{{ old('rea_number', $company->rea_number) }}"
                                   placeholder="123456">
                            @error('rea_number')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="share_capital" class="form-label">Capitale Sociale (€)</label>
                            <input type="number" class="form-control @error('share_capital') is-invalid @enderror"
                                   id="share_capital" name="share_capital"
                                   value="{{ old('share_capital', $company->share_capital) }}"
                                   step="0.01" min="0" placeholder="10000.00">
                            @error('share_capital')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="share_capital_status" class="form-label">Stato Capitale</label>
                            <select class="form-select @error('share_capital_status') is-invalid @enderror"
                                    id="share_capital_status" name="share_capital_status">
                                <option value="">Seleziona...</option>
                                <option value="fully_paid" {{ old('share_capital_status', $company->share_capital_status) == 'fully_paid' ? 'selected' : '' }}>Interamente versato</option>
                                <option value="partially_paid" {{ old('share_capital_status', $company->share_capital_status) == 'partially_paid' ? 'selected' : '' }}>Parzialmente versato</option>
                            </select>
                            @error('share_capital_status')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                </div>

                <div class="mb-3 form-check">
                    <input type="hidden" name="in_liquidation" value="0">
                    <input type="checkbox" class="form-check-input @error('in_liquidation') is-invalid @enderror"
                           id="in_liquidation" name="in_liquidation" value="1"
                           {{ old('in_liquidation', $company->in_liquidation) ? 'checked' : '' }}>
                    <label class="form-check-label" for="in_liquidation">
                        Società in Liquidazione
                    </label>
                    @error('in_liquidation')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </div>

        <!-- Dati Bancari -->
        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="bi bi-credit-card me-2"></i>Dati Bancari</h5>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <label for="bank_name" class="form-label">Nome Banca</label>
                    <input type="text" class="form-control @error('bank_name') is-invalid @enderror"
                           id="bank_name" name="bank_name"
                           value="{{ old('bank_name', $company->bank_name) }}"
                           placeholder="Intesa Sanpaolo">
                    @error('bank_name')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="row">
                    <div class="col-md-8">
                        <div class="mb-3">
                            <label for="iban" class="form-label">IBAN</label>
                            <input type="text" class="form-control @error('iban') is-invalid @enderror"
                                   id="iban" name="iban"
                                   value="{{ old('iban', $company->iban) }}"
                                   maxlength="34" placeholder="IT60X0542811101000000123456">
                            @error('iban')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="mb-3">
                            <label for="swift_bic" class="form-label">SWIFT/BIC</label>
                            <input type="text" class="form-control @error('swift_bic') is-invalid @enderror"
                                   id="swift_bic" name="swift_bic"
                                   value="{{ old('swift_bic', $company->swift_bic) }}"
                                   maxlength="11" placeholder="BCITITMM">
                            @error('swift_bic')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Impostazioni Documenti -->
        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="bi bi-file-text me-2"></i>Impostazioni Documenti</h5>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <label for="invoice_footer" class="form-label">Piè di Pagina Fatture</label>
                    <textarea class="form-control @error('invoice_footer') is-invalid @enderror"
                              id="invoice_footer" name="invoice_footer"
                              rows="3">{{ old('invoice_footer', $company->invoice_footer) }}</textarea>
                    <small class="text-muted">Testo che apparirà nel footer delle fatture (es: termini di pagamento, note legali)</small>
                    @error('invoice_footer')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-3">
                    <label for="quote_footer" class="form-label">Piè di Pagina Preventivi</label>
                    <textarea class="form-control @error('quote_footer') is-invalid @enderror"
                              id="quote_footer" name="quote_footer"
                              rows="3">{{ old('quote_footer', $company->quote_footer) }}</textarea>
                    <small class="text-muted">Testo che apparirà nel footer dei preventivi (es: validità offerta)</small>
                    @error('quote_footer')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-3">
                    <label for="payment_terms" class="form-label">Termini di Pagamento Standard</label>
                    <textarea class="form-control @error('payment_terms') is-invalid @enderror"
                              id="payment_terms" name="payment_terms"
                              rows="2">{{ old('payment_terms', $company->payment_terms) }}</textarea>
                    <small class="text-muted">Condizioni di pagamento standard (es: Bonifico bancario entro 30 giorni)</small>
                    @error('payment_terms')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </div>

        <!-- Note -->
        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="bi bi-sticky me-2"></i>Note</h5>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <label for="notes" class="form-label">Note Interne</label>
                    <textarea class="form-control @error('notes') is-invalid @enderror"
                              id="notes" name="notes"
                              rows="3">{{ old('notes', $company->notes) }}</textarea>
                    <small class="text-muted">Note ad uso interno (non verranno stampate nei documenti)</small>
                    @error('notes')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-between">
            <a href="{{ route('company.index') }}" class="btn btn-secondary">
                <i class="bi bi-x-circle"></i> Annulla
            </a>
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-circle"></i> Salva Modifiche
            </button>
        </div>
    </form>

    @include('partials.it_taxid_validation')
</div>
@endsection
