<?php

namespace App\Http\Controllers;

use App\Models\Patient;
use App\Models\PatientDocument;
use App\Support\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PatientDocumentController extends Controller
{
    public function store(Request $request, Patient $patient): RedirectResponse
    {
        $this->authorize('manageDocuments', $patient);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'], // 10 MB
        ]);

        $file = $request->file('file');
        // Private disk (storage/app/private) — never reachable by public URL.
        $path = $file->store("patient-documents/{$patient->id}", 'private');

        $document = $patient->documents()->create([
            'title' => $validated['title'],
            'file_path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType(),
            'file_size' => $file->getSize(),
            'uploaded_by' => auth()->id(),
        ]);

        AuditLogger::log('patients.document_uploaded', $patient, "Document '{$document->title}' uploaded for {$patient->mr_number}");

        return back()->with('success', 'Document uploaded successfully.');
    }

    /** Streamed download through an authorized route only. */
    public function download(Patient $patient, PatientDocument $document): StreamedResponse
    {
        $this->authorize('viewDocuments', $patient);
        abort_unless($document->patient_id === $patient->id, 404);
        abort_unless(Storage::disk('private')->exists($document->file_path), 404);

        AuditLogger::log('patients.document_downloaded', $patient, "Document '{$document->title}' downloaded for {$patient->mr_number}");

        return Storage::disk('private')->download($document->file_path, $document->original_name);
    }

    public function destroy(Patient $patient, PatientDocument $document): RedirectResponse
    {
        $this->authorize('manageDocuments', $patient);
        abort_unless($document->patient_id === $patient->id, 404);

        Storage::disk('private')->delete($document->file_path);
        $title = $document->title;
        $document->delete();

        AuditLogger::log('patients.document_deleted', $patient, "Document '{$title}' deleted for {$patient->mr_number}");

        return back()->with('success', 'Document deleted.');
    }
}
