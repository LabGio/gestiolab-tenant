@extends('layouts.app')

@section('content')
<div class="container">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1><i class="bi bi-pencil me-2"></i>Modifica Indirizzo</h1>
        <a href="{{ route('company.index') }}" class="btn btn-secondary">
            <i class="bi bi-arrow-left"></i> Torna Indietro
        </a>
    </div>

    <form action="{{ route('company.addresses.update', $address) }}" method="POST">
        @csrf
        @method('PUT')

        <div class="card mb-4">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="bi bi-geo-alt me-2"></i>Informazioni Indirizzo</h5>
            </div>
            <div class="card-body">
                <div class="row">
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="type" class="form-label">Tipo Indirizzo <span class="text-danger">*</span></label>
                            <select class="form-select @error('type') is-invalid @enderror"
                                    id="type" name="type" required>
                                <option value="">Seleziona...</option>
                                <option value="legal" {{ old('type', $address->type) == 'legal' ? 'selected' : '' }}>Sede Legale</option>
                                <option value="operational" {{ old('type', $address->type) == 'operational' ? 'selected' : '' }}>Sede Operativa</option>
                                <option value="warehouse" {{ old('type', $address->type) == 'warehouse' ? 'selected' : '' }}>Magazzino</option>
                                <option value="administrative" {{ old('type', $address->type) == 'administrative' ? 'selected' : '' }}>Sede Amministrativa</option>
                                <option value="billing" {{ old('type', $address->type) == 'billing' ? 'selected' : '' }}>Indirizzo di Fatturazione</option>
                                <option value="shipping" {{ old('type', $address->type) == 'shipping' ? 'selected' : '' }}>Indirizzo di Spedizione</option>
                                <option value="other" {{ old('type', $address->type) == 'other' ? 'selected' : '' }}>Altro</option>
                            </select>
                            @error('type')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="label" class="form-label">Etichetta Personalizzata</label>
                            <input type="text" class="form-control @error('label') is-invalid @enderror"
                                   id="label" name="label"
                                   value="{{ old('label', $address->label) }}"
                                   placeholder="es: Magazzino Milano">
                            <small class="text-muted">Opzionale - Se non specificata verrà usato il tipo</small>
                            @error('label')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="address" class="form-label">Indirizzo <span class="text-danger">*</span></label>
                    <input type="text" class="form-control @error('address') is-invalid @enderror"
                           id="address" name="address"
                           value="{{ old('address', $address->address) }}"
                           placeholder="Via, Piazza e numero civico" required>
                    @error('address')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-3">
                    <label for="address_line_2" class="form-label">Indirizzo (riga 2)</label>
                    <input type="text" class="form-control @error('address_line_2') is-invalid @enderror"
                           id="address_line_2" name="address_line_2"
                           value="{{ old('address_line_2', $address->address_line_2) }}"
                           placeholder="Scala, interno, piano (opzionale)">
                    @error('address_line_2')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="row">
                    <div class="col-md-4">
                        <div class="mb-3">
                            <label for="postal_code" class="form-label">CAP <span class="text-danger">*</span></label>
                            <input type="text" class="form-control @error('postal_code') is-invalid @enderror"
                                   id="postal_code" name="postal_code"
                                   value="{{ old('postal_code', $address->postal_code) }}"
                                   placeholder="20121" maxlength="10" required>
                            @error('postal_code')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="city" class="form-label">Città <span class="text-danger">*</span></label>
                            <input type="text" class="form-control @error('city') is-invalid @enderror"
                                   id="city" name="city"
                                   value="{{ old('city', $address->city) }}"
                                   placeholder="Milano" required>
                            @error('city')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="mb-3">
                            <label for="province" class="form-label">Provincia</label>
                            <input type="text" class="form-control @error('province') is-invalid @enderror"
                                   id="province" name="province"
                                   value="{{ old('province', $address->province) }}"
                                   placeholder="MI" maxlength="2" style="text-transform: uppercase;">
                            @error('province')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="country" class="form-label">Nazione <span class="text-danger">*</span></label>
                    <select class="form-select @error('country') is-invalid @enderror"
                            id="country" name="country" required>
                        <option value="IT" {{ old('country', $address->country) == 'IT' ? 'selected' : '' }}>Italia</option>
                        <option value="SM" {{ old('country', $address->country) == 'SM' ? 'selected' : '' }}>San Marino</option>
                        <option value="VA" {{ old('country', $address->country) == 'VA' ? 'selected' : '' }}>Vaticano</option>
                        <option value="CH" {{ old('country', $address->country) == 'CH' ? 'selected' : '' }}>Svizzera</option>
                        <option value="FR" {{ old('country', $address->country) == 'FR' ? 'selected' : '' }}>Francia</option>
                        <option value="DE" {{ old('country', $address->country) == 'DE' ? 'selected' : '' }}>Germania</option>
                        <option value="ES" {{ old('country', $address->country) == 'ES' ? 'selected' : '' }}>Spagna</option>
                    </select>
                    @error('country')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <hr>

                <div class="row">
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="phone" class="form-label">Telefono</label>
                            <input type="text" class="form-control @error('phone') is-invalid @enderror"
                                   id="phone" name="phone"
                                   value="{{ old('phone', $address->phone) }}"
                                   placeholder="+39 02 1234567">
                            <small class="text-muted">Telefono specifico per questa sede</small>
                            @error('phone')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="email" class="form-label">Email</label>
                            <input type="email" class="form-control @error('email') is-invalid @enderror"
                                   id="email" name="email"
                                   value="{{ old('email', $address->email) }}"
                                   placeholder="sede@azienda.it">
                            <small class="text-muted">Email specifica per questa sede</small>
                            @error('email')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="notes" class="form-label">Note</label>
                    <textarea class="form-control @error('notes') is-invalid @enderror"
                              id="notes" name="notes"
                              rows="3">{{ old('notes', $address->notes) }}</textarea>
                    <small class="text-muted">Note aggiuntive (es: orari di apertura, istruzioni per la consegna)</small>
                    @error('notes')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <hr>

                <div class="mb-3 form-check">
                    <input type="hidden" name="is_default" value="0">
                    <input type="checkbox" class="form-check-input @error('is_default') is-invalid @enderror"
                           id="is_default" name="is_default" value="1"
                           {{ old('is_default', $address->is_default) ? 'checked' : '' }}>
                    <label class="form-check-label" for="is_default">
                        <strong>Imposta come indirizzo predefinito</strong>
                    </label>
                    @error('is_default')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-3 form-check">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" class="form-check-input @error('is_active') is-invalid @enderror"
                           id="is_active" name="is_active" value="1"
                           {{ old('is_active', $address->is_active) ? 'checked' : '' }}>
                    <label class="form-check-label" for="is_active">
                        Indirizzo attivo
                    </label>
                    @error('is_active')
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
</div>
@endsection
