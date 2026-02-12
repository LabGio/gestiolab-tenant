PASSIVE INVOICES - DOWNLOAD ALL REPORT

Correlation ID: {{ $correlationId }}
Timestamp: {{ data_get($context, 'report.started_at') }} -> {{ data_get($context, 'report.ended_at') }}
Duration: {{ data_get($context, 'report.duration_ms') }} ms

Actor:
- user_id: {{ data_get($context, 'actor.user_id') }}
- email: {{ data_get($context, 'actor.email') }}
- name: {{ data_get($context, 'actor.name') }}

Request:
- method: {{ data_get($context, 'request.method') }}
- url: {{ data_get($context, 'request.url') }}
- ip: {{ data_get($context, 'request.ip') }}
- user_agent: {{ data_get($context, 'request.user_agent') }}

Summary:
- paal_source: {{ data_get($context, 'report.paal_source') }}
- paal_cache_stored_at: {{ data_get($context, 'report.paal_cache_stored_at') }}
- documents_total: {{ data_get($context, 'report.documents_total') }}
- documents_ricezione: {{ data_get($context, 'report.documents_ricezione') }}
- downloaded_count: {{ data_get($context, 'report.downloaded_count') }}
- skipped_wrong_direction: {{ data_get($context, 'report.skipped_wrong_direction') }}
- skipped_missing_key: {{ data_get($context, 'report.skipped_missing_key') }}
- skipped_already_present: {{ data_get($context, 'report.skipped_already_present') }}
- skipped_unknown: {{ data_get($context, 'report.skipped_unknown') }}
- errors_count: {{ data_get($context, 'report.errors_count') }}

Downloaded:
@php($downloaded = data_get($context, 'report.downloaded', []))
@if(empty($downloaded))
- (none)
@else
@foreach($downloaded as $row)
- id={{ data_get($row, 'id') }} number={{ data_get($row, 'invoice_number') }} supplier={{ data_get($row, 'supplier_name') }} vat={{ data_get($row, 'supplier_vat') }} total={{ data_get($row, 'total') }} fatturapa_key={{ data_get($row, 'fatturapa_key') }}
@endforeach
@endif

Errors (first 20):
@php($errors = array_slice((array) data_get($context, 'report.errors', []), 0, 20))
@if(empty($errors))
- (none)
@else
@foreach($errors as $err)
- type={{ data_get($err, 'type') }} message={{ data_get($err, 'message') }}
@if(data_get($err, 'source'))
	source={{ data_get($err, 'source') }}
@endif
@if(data_get($err, 'status'))
	status={{ data_get($err, 'status') }}
@endif
@if(data_get($err, 'exception'))
	exception={{ data_get($err, 'exception') }}
@endif
@if(data_get($err, 'url'))
	url={{ data_get($err, 'url') }}
@endif
@if(data_get($err, 'body_snippet'))
	body_snippet={{ data_get($err, 'body_snippet') }}
@endif
@endforeach
@endif
