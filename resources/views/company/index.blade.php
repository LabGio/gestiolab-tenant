@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1><i class="bi bi-building me-2"></i>Dati Aziendali</h1>
        <a href="{{ route('company.edit') }}" class="btn btn-primary">
            <i class="bi bi-pencil"></i> Modifica Dati
        </a>
        <a href="{{ route('company.assistance.edit') }}" class="btn btn-outline-primary">Impostazioni assistenza</a>
    </div>

    @if($company)
        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="bi bi-info-circle me-2"></i>Informazioni Aziendali</h5>
            </div>
            <div class="card-body">
                @php($logoPath = \App\Services\TenantCompanyLogo::diskPath($company->logo_path))
                @if($logoPath)
                    <div class="mb-3">
                        <img src="{{ route('company.logo', ['filename' => \App\Services\TenantCompanyLogo::routeFile($logoPath)]) }}" alt="Logo Azienda" style="max-height: 90px; max-width: 100%; border: 1px solid #dee2e6; border-radius: 4px; padding: 4px;">
                    </div>
                @else
                    <div class="alert alert-warning py-2 mb-3">
                        <i class="bi bi-exclamation-triangle me-1"></i> {{ $company->logo_path ? 'Il logo precedente non è più utilizzabile: carica il logo dell’azienda.' : 'Nessun logo caricato: i documenti PDF verranno generati senza logo.' }}
                    </div>
                @endif
                <div class="row">
                    <div class="col-md-6">
                        <table class="table table-borderless">
                            <tr>
                                <th style="width: 200px;">Ragione Sociale:</th>
                                <td><strong>{{ $company->full_name }}</strong></td>
                            </tr>
                            <tr>
                                <th>Partita IVA:</th>
                                <td>{{ $company->vat_number ?? '-' }}</td>
                            </tr>
                            <tr>
                                <th>Codice Fiscale:</th>
                                <td>{{ $company->tax_code ?? '-' }}</td>
                            </tr>
                            <tr>
                                <th>Forma Giuridica:</th>
                                <td>{{ $company->legal_form ?? '-' }}</td>
                            </tr>
                            <tr>
                                <th>Regime Fiscale:</th>
                                <td>{{ $company->tax_regime ?? '-' }}</td>
                            </tr>
                        </table>
                    </div>
                    <div class="col-md-6">
                        <table class="table table-borderless">
                            <tr>
                                <th style="width: 200px;">Telefono:</th>
                                <td>{{ $company->phone ?? '-' }}</td>
                            </tr>
                            <tr>
                                <th>Cellulare:</th>
                                <td>{{ $company->mobile ?? '-' }}</td>
                            </tr>
                            <tr>
                                <th>Email:</th>
                                <td>{{ $company->email ?? '-' }}</td>
                            </tr>
                            <tr>
                                <th>PEC:</th>
                                <td>{{ $company->pec ?? '-' }}</td>
                            </tr>
                            <tr>
                                <th>Sito Web:</th>
                                <td>
                                    @if($company->website)
                                        <a href="{{ $company->website }}" target="_blank">{{ $company->website }}</a>
                                    @else
                                        -
                                    @endif
                                </td>
                            </tr>
                        </table>
                    </div>
                </div>

                @if($company->rea_info || $company->share_capital)
                    <hr>
                    <h6 class="text-muted mb-3">Dati REA e Capitale Sociale</h6>
                    <div class="row">
                        <div class="col-md-6">
                            <table class="table table-borderless">
                                <tr>
                                    <th style="width: 200px;">REA:</th>
                                    <td>{{ $company->rea_info ?? '-' }}</td>
                                </tr>
                                <tr>
                                    <th>Capitale Sociale:</th>
                                    <td>
                                        @if($company->share_capital)
                                            € {{ number_format($company->share_capital, 2, ',', '.') }}
                                            @if($company->share_capital_status)
                                                ({{ $company->share_capital_status === 'fully_paid' ? 'Interamente versato' : 'Parzialmente versato' }})
                                            @endif
                                        @else
                                            -
                                        @endif
                                    </td>
                                </tr>
                                <tr>
                                    <th>In Liquidazione:</th>
                                    <td>
                                        @if($company->in_liquidation)
                                            <span class="badge bg-warning">Sì</span>
                                        @else
                                            <span class="badge bg-success">No</span>
                                        @endif
                                    </td>
                                </tr>
                            </table>
                        </div>
                    </div>
                @endif

                @if($company->sdi_code || $company->bank_name || $company->iban)
                    <hr>
                    <h6 class="text-muted mb-3">Fatturazione Elettronica e Dati Bancari</h6>
                    <div class="row">
                        <div class="col-md-6">
                            <table class="table table-borderless">
                                <tr>
                                    <th style="width: 200px;">Codice SDI:</th>
                                    <td>{{ $company->sdi_code ?? '-' }}</td>
                                </tr>
                            </table>
                        </div>
                        <div class="col-md-6">
                            <table class="table table-borderless">
                                <tr>
                                    <th style="width: 200px;">Banca:</th>
                                    <td>{{ $company->bank_name ?? '-' }}</td>
                                </tr>
                                <tr>
                                    <th>IBAN:</th>
                                    <td>{{ $company->iban ?? '-' }}</td>
                                </tr>
                                <tr>
                                    <th>SWIFT/BIC:</th>
                                    <td>{{ $company->swift_bic ?? '-' }}</td>
                                </tr>
                            </table>
                        </div>
                    </div>
                @endif

                @if($company->invoice_footer || $company->quote_footer || $company->payment_terms)
                    <hr>
                    <h6 class="text-muted mb-3">Impostazioni Documenti</h6>
                    @if($company->invoice_footer)
                        <div class="mb-3">
                            <strong>Piè di Pagina Fatture:</strong>
                            <p class="mb-0 text-muted">{{ $company->invoice_footer }}</p>
                        </div>
                    @endif
                    @if($company->quote_footer)
                        <div class="mb-3">
                            <strong>Piè di Pagina Preventivi:</strong>
                            <p class="mb-0 text-muted">{{ $company->quote_footer }}</p>
                        </div>
                    @endif
                    @if($company->payment_terms)
                        <div class="mb-3">
                            <strong>Termini di Pagamento:</strong>
                            <p class="mb-0 text-muted">{{ $company->payment_terms }}</p>
                        </div>
                    @endif
                @endif

                @if($company->notes)
                    <hr>
                    <h6 class="text-muted mb-3">Note</h6>
                    <p class="text-muted">{{ $company->notes }}</p>
                @endif
            </div>
        </div>

        <!-- Indirizzi -->
        <div class="card">
            <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-geo-alt me-2"></i>Indirizzi</h5>
                <a href="{{ route('company.addresses.create') }}" class="btn btn-light btn-sm">
                    <i class="bi bi-plus-circle"></i> Aggiungi Indirizzo
                </a>
            </div>
            <div class="card-body">
                @if($addresses->count() > 0)
                    <div class="row">
                        @foreach($addresses as $address)
                            <div class="col-md-6 mb-3">
                                <div class="card h-100 {{ $address->is_default ? 'border-primary' : '' }}">
                                    <div class="card-body">
                                        <div class="d-flex justify-content-between align-items-start mb-2">
                                            <div>
                                                <h6 class="card-title mb-1">
                                                    {{ $address->display_name }}
                                                    @if($address->is_default)
                                                        <span class="badge bg-primary ms-2">Predefinito</span>
                                                    @endif
                                                </h6>
                                                <span class="badge bg-secondary">{{ $address->type_label }}</span>
                                            </div>
                                            <div class="dropdown">
                                                <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                                    <i class="bi bi-three-dots-vertical"></i>
                                                </button>
                                                <ul class="dropdown-menu dropdown-menu-end action-menu">
                                                    <li>
                                                        <a class="dropdown-item action-item action-edit" href="{{ route('company.addresses.edit', $address) }}">
                                                            <i class="bi bi-pencil"></i> Modifica
                                                        </a>
                                                    </li>
                                                    @if(!$address->is_default)
                                                        <li>
                                                            <form action="{{ route('company.addresses.default', $address) }}" method="POST">
                                                                @csrf
                                                                <button type="submit" class="dropdown-item action-item action-default">
                                                                    <i class="bi bi-star"></i> Imposta come Predefinito
                                                                </button>
                                                            </form>
                                                        </li>
                                                    @endif
                                                    <li><hr class="dropdown-divider"></li>
                                                    <li>
                                                        <form action="{{ route('company.addresses.destroy', $address) }}" method="POST" onsubmit="return confirm('Sei sicuro di voler eliminare questo indirizzo?')">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button type="submit" class="dropdown-item action-item action-delete">
                                                                <i class="bi bi-trash"></i> Elimina
                                                            </button>
                                                        </form>
                                                    </li>
                                                </ul>
                                            </div>
                                        </div>

                                        <div class="mt-3">
                                            <p class="mb-2 text-muted">{!! nl2br(e($address->full_address)) !!}</p>

                                            @if($address->phone)
                                                <p class="mb-1"><i class="bi bi-telephone"></i> {{ $address->phone }}</p>
                                            @endif

                                            @if($address->email)
                                                <p class="mb-1"><i class="bi bi-envelope"></i> {{ $address->email }}</p>
                                            @endif

                                            @if($address->notes)
                                                <p class="mb-0 mt-2 text-muted small">
                                                    <i class="bi bi-info-circle"></i> {{ $address->notes }}
                                                </p>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="alert alert-info">
                        <i class="bi bi-info-circle"></i> Nessun indirizzo configurato.
                        <a href="{{ route('company.addresses.create') }}" class="alert-link">Aggiungi il primo indirizzo</a>
                    </div>
                @endif
            </div>
        </div>
    @else
        <div class="alert alert-warning">
            <i class="bi bi-exclamation-triangle"></i> Nessuna azienda configurata.
            <a href="{{ route('company.edit') }}" class="alert-link">Configura i dati aziendali</a>
        </div>
    @endif
</div>
@endsection
