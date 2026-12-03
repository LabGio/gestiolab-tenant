@extends('layouts.app')

@section('content')
<div class="container">
    <h1 class="h3">Impostazioni assistenza</h1>
    <a href="{{ route('company.index') }}" class="btn btn-outline-secondary mb-3">Dati aziendali</a>
    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    <form method="POST" action="{{ route('company.assistance.update') }}">
        @csrf
        @method('PUT')
        @include('company._assistance_fields', ['fieldPrefix' => 'assistance'])
        <button type="submit" class="btn btn-primary mt-3">Salva impostazioni</button>
    </form>
</div>
@endsection
