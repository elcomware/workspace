<?php

namespace Modules\Integrations\Services\Google;

use App\Contracts\Media\PublishedWebsiteDocument;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class GoogleDriveUpload
{
    private const string API = 'https://www.googleapis.com/drive/v3/files';

    public function allocate(#[\SensitiveParameter] string $token): string
    {
        $response = $this->request($token)->get(self::API.'/generateIds', ['count' => 1, 'space' => 'drive', 'type' => 'files']);
        $this->authorize($response);
        $id = $response->json('ids.0');
        if (! $response->successful() || ! is_string($id) || preg_match('/\A[A-Za-z0-9_-]{1,128}\z/', $id) !== 1) {
            abort(503);
        }

        return $id;
    }

    public function upload(#[\SensitiveParameter] string $token, string $id, #[\SensitiveParameter] PublishedWebsiteDocument $document): void
    {
        $boundary = 'workspace_drive_'.bin2hex(random_bytes(24));
        $metadata = json_encode(['id' => $id, 'name' => $document->name, 'mimeType' => $document->mediaType], JSON_THROW_ON_ERROR);
        $contents = '--'.$boundary."\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n"
            .$metadata."\r\n--".$boundary."\r\nContent-Type: ".$document->mediaType."\r\n\r\n"
            .$document->contents."\r\n--".$boundary."--\r\n";
        $fields = 'id,mimeType,size,sha256Checksum,trashed';

        try {
            $response = $this->request($token)->withBody($contents, 'multipart/related; boundary='.$boundary)
                ->post('https://www.googleapis.com/upload/drive/v3/files?'.http_build_query([
                    'uploadType' => 'multipart', 'ignoreDefaultVisibility' => 'true', 'fields' => $fields,
                ]));
            if ($response->status() === 409) {
                $response = $this->request($token)->get(self::API.'/'.rawurlencode($id), ['fields' => $fields]);
            }
        } catch (ConnectionException) {
            // A timeout can mean Drive created the file. The reserved ID must
            // survive; a subsequent explicit retry reuses that same identifier.
            throw new HttpException(503);
        }

        $this->authorize($response);
        $size = $response->json('size');
        if (! $response->successful() || $response->json('id') !== $id || $response->json('trashed') !== false
            || $response->json('mimeType') !== $document->mediaType
            || (! is_int($size) && ! is_string($size)) || (string) $size !== (string) strlen($document->contents)
            || $response->json('sha256Checksum') !== $document->sha256) {
            abort(503);
        }
    }

    private function request(#[\SensitiveParameter] string $token): PendingRequest
    {
        return Http::acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(10)->withToken($token);
    }

    private function authorize(Response $response): void
    {
        if ($response->status() === 401) {
            throw new HttpException(401);
        }
    }
}
