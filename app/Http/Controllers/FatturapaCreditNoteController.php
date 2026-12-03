<?php

namespace App\Http\Controllers;

use App\Models\CreditNote;
use App\Services\CreditNoteFatturaPaXmlGenerator;
use App\Services\FatturapaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class FatturapaCreditNoteController extends Controller
{
    private ?FatturapaService $fatturapaService = null;

    public function __construct()
    {
        $this->middleware('auth');
    }

    private function service(): FatturapaService
    {
        if ($this->fatturapaService) {
            return $this->fatturapaService;
        }

        $this->fatturapaService = new FatturapaService();
        return $this->fatturapaService;
    }

    public function send(Request $request, CreditNote $creditNote): RedirectResponse
    {
        if (!(bool) app(\App\Services\TenantFeatures::class)->enabled('fatturapa_send')) {
            return redirect()
                ->route('credit-notes.show', $creditNote)
                ->with('warning', 'Invio a FatturaPA disabilitato in configurazione.');
        }
        $creditNote->assertDocumentIssued();

        if ($creditNote->isSentToFatturapa()) {
            return redirect()
                ->route('credit-notes.show', $creditNote)
                ->with('warning', 'Questa nota di credito è già stata inviata a FatturaPA');
        }

        try {
            $service = $this->service();

            if (!$service->verify()) {
                return redirect()
                    ->back()
                    ->with('error', 'Impossibile connettersi a FatturaPA. Verificare la configurazione.');
            }

            $generator = new CreditNoteFatturaPaXmlGenerator($creditNote);
            $payload = $generator->generate();
            $xmlContent = $payload['xml'];
            $fileName = $payload['filename'];

            $uploadStartData = $service->uploadStart($fileName);
            if (!$uploadStartData) {
                throw new \Exception('Impossibile avviare l\'upload a FatturaPA');
            }

            if (!isset($uploadStartData['Complete'])) {
                throw new \Exception('Risposta incompleta da FatturaPA');
            }

            $uploadUrl = $uploadStartData['Complete'];
            if (!$service->uploadFile($uploadUrl, $xmlContent, $fileName)) {
                throw new \Exception('Errore durante il caricamento del file XML');
            }

            $xmlPath = 'fatturapa/credit-notes/' . $fileName;
            Storage::disk('local')->put($xmlPath, $xmlContent);

            if (!$service->uploadStop($uploadStartData['Name'] ?? $fileName)) {
                throw new \Exception('Errore nel completamento dell\'upload');
            }

            $creditNote->update([
                'fatturapa_key' => $uploadStartData['Name'] ?? $fileName,
                'fatturapa_status' => 'sent',
                'fatturapa_sent_at' => now(),
                'fatturapa_xml_path' => $xmlPath,
                'fatturapa_error_message' => null,
                'fatturapa_error_details' => null,
            ]);

            Log::info('Nota di credito inviata a FatturaPA', [
                'credit_note_id' => $creditNote->id,
                'credit_note_number' => $creditNote->credit_note_number,
                'fatturapa_key' => $creditNote->fatturapa_key,
            ]);

            return redirect()
                ->route('credit-notes.show', $creditNote)
                ->with('success', 'Nota di credito inviata con successo a FatturaPA');
        } catch (\Exception $e) {
            Log::error('Errore durante l\'invio della nota di credito a FatturaPA', [
                'credit_note_id' => $creditNote->id,
                'error' => $e->getMessage(),
            ]);

            $creditNote->update([
                'fatturapa_status' => 'error',
                'fatturapa_error_message' => $e->getMessage(),
                'fatturapa_error_details' => [
                    'timestamp' => now()->toIso8601String(),
                    'trace' => class_basename($e),
                ],
            ]);

            return redirect()
                ->back()
                ->with('error', 'Errore durante l\'invio: ' . $e->getMessage());
        }
    }

    public function checkStatus(CreditNote $creditNote): RedirectResponse
    {
        try {
            if (!$creditNote->isSentToFatturapa()) {
                return redirect()
                    ->back()
                    ->with('warning', 'Nota di credito non inviata a FatturaPA');
            }

            $service = $this->service();
            $poolData = $service->getPool();
            if (!$poolData) {
                return redirect()
                    ->back()
                    ->with('warning', 'Impossibile recuperare lo stato da FatturaPA');
            }

            // Logica semplificata come per le fatture (placeholder)
            $docKeyToFind = $creditNote->fatturapa_key;
            $found = false;

            if (isset($poolData['documenti']) && is_array($poolData['documenti'])) {
                foreach ($poolData['documenti'] as $doc) {
                    if (isset($doc['id']) && $doc['id'] === $docKeyToFind) {
                        $found = true;
                        $creditNote->update([
                            'fatturapa_status' => 'accepted',
                            'fatturapa_accepted_at' => now(),
                        ]);
                        break;
                    }
                }
            }

            if (!$found) {
                Log::warning('Nota di credito non trovata nel pool di FatturaPA', [
                    'credit_note_id' => $creditNote->id,
                    'fatturapa_key' => $docKeyToFind,
                ]);
            }

            return redirect()
                ->back()
                ->with('success', 'Stato aggiornato');
        } catch (\Exception $e) {
            Log::error('Errore nel check dello stato (nota di credito)', [
                'credit_note_id' => $creditNote->id,
                'error' => $e->getMessage(),
            ]);

            return redirect()
                ->back()
                ->with('error', 'Errore nel recupero dello stato');
        }
    }

    public function downloadXml(CreditNote $creditNote)
    {
        if (!$creditNote->fatturapa_xml_path || !Storage::disk('local')->exists($creditNote->fatturapa_xml_path)) {
            return redirect()->back()->with('error', 'File XML non disponibile');
        }

        $downloadName = 'NotaCredito_' . ($creditNote->credit_note_number ?: $creditNote->id) . '.xml';
        return response()->download(Storage::disk('local')->path($creditNote->fatturapa_xml_path), $downloadName);
    }

    public function downloadReceipt(CreditNote $creditNote)
    {
        try {
            if (!$creditNote->fatturapa_key) {
                return redirect()->back()->with('error', 'Nota di credito non inviata');
            }

            // se già salvata localmente
            if ($creditNote->fatturapa_receipt_path && Storage::disk('local')->exists($creditNote->fatturapa_receipt_path)) {
                $downloadName = 'Ricevuta_' . ($creditNote->credit_note_number ?: $creditNote->id) . '.xml';
                return response()->download(Storage::disk('local')->path($creditNote->fatturapa_receipt_path), $downloadName);
            }

            // al momento non abbiamo endpoint receipt specifico nel service;
            // manteniamo coerenza con fatture: richiede una notifica file dal Pool.
            return redirect()->back()->with('warning', 'Ricevuta non ancora disponibile: recuperala dalle Notifiche (Pool) quando presente.');
        } catch (\Exception $e) {
            Log::error('Errore nel download della ricevuta (nota di credito)', [
                'credit_note_id' => $creditNote->id,
                'error' => $e->getMessage(),
            ]);

            return redirect()->back()->with('error', 'Errore nel download della ricevuta');
        }
    }
}
