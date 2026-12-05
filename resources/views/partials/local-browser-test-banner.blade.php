@if (app()->environment('local') && config('local_browser_test.enabled'))
    <div class="alert alert-warning rounded-0 mb-0" role="status">
        Test locale: solo dati fittizi.
        @if (config('mail.default') === 'array')
            Email non consegnate (mailer array).
        @else
            Email deviate alla casella di test locale.
        @endif
        FatturaPA e automazioni bloccati.
    </div>
@endif
