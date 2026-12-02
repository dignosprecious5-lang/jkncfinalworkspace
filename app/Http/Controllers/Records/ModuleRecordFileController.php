<?php

namespace App\Http\Controllers\Records;

use App\Http\Controllers\Controller;
use App\Services\Records\ModuleRecordsDirectoryService;
use App\Services\Records\RecordFileStreamer;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams or downloads an Approved Official Record file directly inside the
 * Company or Transmittal Records section without redirecting to /records.
 */
class ModuleRecordFileController extends Controller
{
    public function __construct(
        private readonly ModuleRecordsDirectoryService $directory,
    ) {}

    public function previewCompanyFile(Request $request, RecordFileStreamer $streamer, string $file): StreamedResponse
    {
        $resolved = $this->directory->resolveAuthorizedModuleFile($request, 'company', $file);

        return $streamer->stream($resolved);
    }

    public function downloadCompanyFile(Request $request, RecordFileStreamer $streamer, string $file): StreamedResponse
    {
        $resolved = $this->directory->resolveAuthorizedModuleFile($request, 'company', $file);

        return $streamer->download($resolved);
    }

    public function previewTransmittalFile(Request $request, RecordFileStreamer $streamer, string $file): StreamedResponse
    {
        $resolved = $this->directory->resolveAuthorizedModuleFile($request, 'transmittal', $file);

        return $streamer->stream($resolved);
    }

    public function downloadTransmittalFile(Request $request, RecordFileStreamer $streamer, string $file): StreamedResponse
    {
        $resolved = $this->directory->resolveAuthorizedModuleFile($request, 'transmittal', $file);

        return $streamer->download($resolved);
    }
}
