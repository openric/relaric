<?php

// RelaRiC - transfer from SharePoint or Microsoft 365 (openric/relaric#76), through the transfer offer and selection
// of #64. A folder of a SharePoint document library is offered as a manifest of its files and their metadata, read with
// Microsoft Graph under the institution's own app registration; the archive selects items with reasons as for any offer;
// only the files of the lines taken on are copied when the offer is packaged, each checked on arrival against the size
// and QuickXorHash SharePoint gives for it; on ingest, the SharePoint title and description are offered to each item's
// description as proposals, never written into it. Off until an administrator adds a connection.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// After Heratio's ahg-sharepoint GraphClientService (client credentials, a cached token, a retry on 401, downloads that
// follow redirects only to Microsoft's download hosts) and SharePointBrowserService. Changed: Heratio also subscribes to
// change notifications, ingests automatically by rules and pushes records back; none of that is carried here, where a
// transfer is always offered and selected first.

namespace App\Transfers;

use App\Audit\AuditLog;
use App\Models\Institution;
use App\Models\SharePointConnection;
use App\Models\TransferOffer;
use App\Models\TransferOfferLine;
use App\Models\User;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class SharePoint
{
    private const TOKEN_URL = 'https://login.microsoftonline.com/%s/oauth2/v2.0/token';

    private const GRAPH = 'https://graph.microsoft.com/v1.0';

    /** Where a download may be redirected: Microsoft's own download hosts only. */
    private const DOWNLOAD_HOST_SUFFIXES = ['.sharepoint.com', '.svc.ms', '.microsoft.com'];

    /** At most this many files in one offer, as a manifest allows. */
    public const MAX_FILES = 5000;

    /** The SharePoint columns offered to the description as proposals: column => ISAD(G) element. Its Title is already the line's title. */
    private const PROPOSED = ['Description' => 'scope-and-content', '_ExtendedDescription' => 'scope-and-content', 'Comments' => 'scope-and-content'];

    public static function token(SharePointConnection $connection, bool $fresh = false): string
    {
        $key = 'sharepoint-token-'.$connection->id;
        if (! $fresh && is_string($cached = Cache::get($key))) {
            return $cached;
        }
        $response = Http::asForm()->timeout(15)->post(sprintf(self::TOKEN_URL, rawurlencode($connection->tenant_id)), ['client_id' => $connection->client_id,
            'client_secret' => $connection->client_secret, 'scope' => 'https://graph.microsoft.com/.default', 'grant_type' => 'client_credentials']);
        if (! $response->successful() || ! is_string($token = $response->json('access_token'))) {
            $connection->update(['last_error' => mb_substr('Token: HTTP '.$response->status().' '.(string) $response->json('error_description'), 0, 2000)]);
            throw ValidationException::withMessages(['sharepoint' => __('Microsoft refused the app registration: check the tenant, client ID and secret.')]);
        }
        Cache::put($key, $token, max(60, (int) $response->json('expires_in', 3600) - 60));
        $connection->update(['last_error' => null, 'last_token_at' => now()]);

        return $token;
    }

    /** A Graph GET, by path or by an @odata.nextLink on Graph itself; a 401 fetches a new token once. */
    public function get(SharePointConnection $connection, string $path): array
    {
        $url = str_starts_with($path, 'https://') ? $path : self::GRAPH.$path;
        str_starts_with($url, self::GRAPH.'/') || throw new RuntimeException('Not a Microsoft Graph address: '.$url);
        $send = fn (bool $fresh) => Http::withToken(self::token($connection, $fresh))->acceptJson()->timeout(30)->get($url);
        $response = $send(false);
        if ($response->status() === 401) {
            $response = $send(true);
        }
        if (! $response->successful()) {
            throw ValidationException::withMessages(['sharepoint' => __('SharePoint answered :status: :message', ['status' => $response->status(), 'message' => (string) ($response->json('error.message') ?? '')])]);
        }

        return (array) $response->json();
    }

    /**
     * The drive and folder named by a site address (https://tenant.sharepoint.com/sites/Name), a library's name (empty
     * for the site's default library) and a folder path in it (empty for its top).
     *
     * @return array{drive: string, folder: string}
     */
    public function folder(SharePointConnection $connection, string $siteUrl, string $library, string $path): array
    {
        $site = parse_url(trim($siteUrl));
        $host = strtolower((string) ($site['host'] ?? ''));
        (($site['scheme'] ?? '') === 'https' && str_ends_with($host, '.sharepoint.com')) || throw ValidationException::withMessages(['site' => __('Give the site address, such as https://example.sharepoint.com/sites/Registry.')]);
        $siteId = $this->get($connection, '/sites/'.$host.':'.rtrim((string) ($site['path'] ?? '/'), '/').':')['id'] ?? throw ValidationException::withMessages(['site' => __('SharePoint has no such site.')]);
        $drives = $this->get($connection, '/sites/'.rawurlencode($siteId).'/drives')['value'] ?? [];
        $library = trim($library);
        $drive = collect($drives)->first(fn ($d) => $library === '' ? ($d['name'] ?? '') === 'Documents' || ($d['name'] ?? '') === 'Shared Documents' : strcasecmp((string) ($d['name'] ?? ''), $library) === 0)
            ?? ($library === '' ? ($drives[0] ?? null) : null) ?? throw ValidationException::withMessages(['library' => __('The site has no library called :name.', ['name' => $library])]);
        $path = trim(str_replace('\\', '/', $path), '/');
        $folder = $path === '' ? $this->get($connection, '/drives/'.rawurlencode($drive['id']).'/root')
            : $this->get($connection, '/drives/'.rawurlencode($drive['id']).'/root:/'.implode('/', array_map('rawurlencode', explode('/', $path))).':');
        isset($folder['folder']) || throw ValidationException::withMessages(['folder' => __('That path is not a folder.')]);

        return ['drive' => (string) $drive['id'], 'folder' => (string) $folder['id']];
    }

    /**
     * The files in a folder and its subfolders, each with its path, size, type, dates, QuickXorHash and library columns.
     *
     * @return list<array<string, mixed>>
     */
    public function files(SharePointConnection $connection, string $drive, string $folder, string $prefix = ''): array
    {
        $files = [];
        $next = '/drives/'.rawurlencode($drive).'/items/'.rawurlencode($folder).'/children?$top=200&$expand=listItem($expand=fields)';
        while ($next !== null) {
            $page = $this->get($connection, $next);
            foreach ($page['value'] ?? [] as $item) {
                $path = ltrim($prefix.'/'.($item['name'] ?? ''), '/');
                if (isset($item['folder'])) {
                    array_push($files, ...$this->files($connection, $drive, (string) $item['id'], $path));
                } elseif (isset($item['file'])) {
                    $files[] = ['id' => (string) $item['id'], 'path' => $path, 'name' => (string) $item['name'], 'size' => (int) ($item['size'] ?? 0),
                        'mime' => $item['file']['mimeType'] ?? null, 'quick_xor' => $item['file']['hashes']['quickXorHash'] ?? null,
                        'created' => substr((string) ($item['fileSystemInfo']['createdDateTime'] ?? $item['createdDateTime'] ?? ''), 0, 10),
                        'modified' => substr((string) ($item['fileSystemInfo']['lastModifiedDateTime'] ?? $item['lastModifiedDateTime'] ?? ''), 0, 10),
                        'fields' => array_filter((array) ($item['listItem']['fields'] ?? []), fn ($v, $k) => is_scalar($v) && ! str_starts_with((string) $k, '@') && ! in_array($k, ['id', 'ContentType', 'FileLeafRef', 'FileSizeDisplay', 'ItemChildCount', 'FolderChildCount', '_ComplianceFlags', '_ComplianceTag', '_ComplianceTagWrittenTime', '_ComplianceTagUserId', '_DisplayName', 'Edit', 'LinkFilenameNoMenu', 'LinkFilename', 'DocIcon', 'AppAuthorLookupId', 'AppEditorLookupId', 'AuthorLookupId', 'EditorLookupId'], true), ARRAY_FILTER_USE_BOTH)];
                }
                count($files) <= self::MAX_FILES || throw ValidationException::withMessages(['folder' => __('The folder holds more than :max files; offer a smaller folder.', ['max' => self::MAX_FILES])]);
            }
            $next = $page['@odata.nextLink'] ?? null;
        }

        return $files;
    }

    /** Offer a SharePoint folder: one manifest line a file, as any offer is decided. */
    public function offer(Institution $institution, SharePointConnection $connection, array $data, User $actor): TransferOffer
    {
        $connection->institution_id === $institution->id && $connection->is_active || throw ValidationException::withMessages(['connection' => __('Choose a SharePoint connection.')]);
        ['drive' => $drive, 'folder' => $folder] = $this->folder($connection, (string) ($data['site'] ?? ''), (string) ($data['library'] ?? ''), (string) ($data['path'] ?? ''));
        $files = $this->files($connection, $drive, $folder);
        $files !== [] || throw ValidationException::withMessages(['folder' => __('The folder holds no files.')]);
        $lines = array_map(fn ($f) => ['reference' => mb_substr($f['path'], 0, 2000), 'title' => (string) ($f['fields']['Title'] ?? '') ?: $f['name'],
            'dates' => trim(($f['created'] ?: '').($f['modified'] && $f['modified'] !== $f['created'] ? '/'.$f['modified'] : '')) ?: null,
            'extent' => trans_choice(':count byte|:count bytes', $f['size'], ['count' => number_format($f['size'], 0, '.', ' ')]), 'format' => $f['mime']], $files);

        return DB::transaction(function () use ($institution, $connection, $data, $actor, $lines, $files, $drive) {
            $offer = app(TransferOffers::class)->submit($institution, ['body' => $data['body'] ?? null, 'destination' => $data['destination'] ?? null, 'title' => $data['title'] ?? null,
                'description' => $data['description'] ?? null, 'disposal_authority' => $data['disposal_authority'] ?? null,
                'custodial_history' => $data['custodial_history'] ?? __('Kept in SharePoint, :site, library :library, folder :path.', ['site' => trim((string) ($data['site'] ?? '')),
                    'library' => trim((string) ($data['library'] ?? '')) ?: 'Documents', 'path' => trim((string) ($data['path'] ?? '')) ?: '/']),
                'lines' => $lines], $actor, 'sharepoint');
            $offer->update(['sharepoint_connection_id' => $connection->id, 'source_drive_id' => $drive]);
            foreach ($offer->lines as $i => $line) {
                $line->update(['source_item_id' => $files[$i]['id'], 'source_size' => $files[$i]['size'], 'source_quick_xor' => $files[$i]['quick_xor'], 'source_metadata' => $files[$i]['fields'] ?: null]);
            }

            return $offer->fresh();
        });
    }

    /**
     * Copy one line's file into $dir, checked against the size and QuickXorHash SharePoint gave when it was offered.
     * A file changed in SharePoint since then is refused: offer it again.
     */
    public function copy(TransferOffer $offer, TransferOfferLine $line, string $dir): void
    {
        $connection = $offer->sharePointConnection ?? throw ValidationException::withMessages(['offer' => __('The SharePoint connection of this offer is gone.')]);
        $name = DirectoryHash::safeName(basename(str_replace('\\', '/', $line->reference)));
        @mkdir($dir, 0700, true);
        $target = $dir.'/'.$name;
        $url = self::GRAPH.'/drives/'.rawurlencode((string) $offer->source_drive_id).'/items/'.rawurlencode((string) $line->source_item_id).'/content';
        $request = fn (string $url, bool $token): PendingRequest => ($token ? Http::withToken(self::token($connection)) : Http::withOptions([]))->withoutRedirecting()->timeout(300)->withOptions(['sink' => $target]);
        $response = $request($url, true)->get($url);
        for ($hop = 0; $response->redirect(); $hop++) {
            $location = trim((string) $response->header('Location'));
            ($hop < 3 && self::isMicrosoftDownloadHost($location)) || throw ValidationException::withMessages(['offer' => __('SharePoint sent the file of line :n to a host that is not Microsoft\'s; it was not copied.', ['n' => $line->line_no])]);
            $response = $request($location, false)->get($location);
        }
        $this->checked($response, $line, $target);
    }

    private function checked(Response $response, TransferOfferLine $line, string $target): void
    {
        $response->successful() || throw ValidationException::withMessages(['offer' => __('SharePoint did not send the file of line :n (HTTP :status).', ['n' => $line->line_no, 'status' => $response->status()])]);
        // ponytail: a faked client (tests) does not honour the sink option; the body is then written here. Real downloads stream.
        is_file($target) || file_put_contents($target, $response->body());
        $size = (int) filesize($target);
        $hash = QuickXorHash::file($target);
        if (($line->source_size !== null && $size !== (int) $line->source_size) || ($line->source_quick_xor && ! hash_equals((string) $line->source_quick_xor, $hash))) {
            @unlink($target);
            throw ValidationException::withMessages(['offer' => __('The file of line :n (:ref) is not the one offered: it changed in SharePoint or on the way. Offer it again.', ['n' => $line->line_no, 'ref' => $line->reference])]);
        }
    }

    /** The SharePoint title and description of a line, as proposals for its description: fields for ProposalService. */
    public static function proposals(TransferOfferLine $line): array
    {
        $fields = [];
        foreach (self::PROPOSED as $column => $element) {
            $text = trim((string) ($line->source_metadata[$column] ?? ''));
            if ($text !== '' && ! collect($fields)->contains(fn ($f) => $f['field'] === $element)) {
                $fields[] = ['field' => $element, 'text' => mb_substr($text, 0, $element === 'title' ? 1024 : 20000), 'evidence' => __('SharePoint column :column of :ref', ['column' => $column, 'ref' => $line->reference])];
            }
        }

        return $fields;
    }

    public static function isMicrosoftDownloadHost(string $url): bool
    {
        $parts = parse_url($url);
        if (! is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['port'])) {
            return false;
        }
        $host = strtolower(rtrim($parts['host'], '.'));

        return $host === 'graph.microsoft.com' || collect(self::DOWNLOAD_HOST_SUFFIXES)->contains(fn ($suffix) => str_ends_with($host, $suffix));
    }

    public function saveConnection(Institution $institution, array $data, User $actor, ?SharePointConnection $connection = null): SharePointConnection
    {
        $errors = [];
        trim((string) ($data['label'] ?? '')) !== '' || $errors['label'] = __('Give the connection a name.');
        preg_match('/^[0-9a-f-]{36}$|^[a-z0-9.-]+\.onmicrosoft\.com$/i', trim((string) ($data['tenant_id'] ?? ''))) || $errors['tenant_id'] = __('The tenant is its directory ID or its onmicrosoft.com name.');
        preg_match('/^[0-9a-f-]{36}$/i', trim((string) ($data['client_id'] ?? ''))) || $errors['client_id'] = __('The client ID is the app registration\'s application ID.');
        trim((string) ($data['client_secret'] ?? '')) !== '' || $connection?->client_secret || $errors['client_secret'] = __('Give the client secret.');
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        $values = ['label' => mb_substr(trim($data['label']), 0, 200), 'tenant_id' => trim($data['tenant_id']), 'client_id' => trim($data['client_id']), 'is_active' => (bool) ($data['is_active'] ?? false)]
            + (trim((string) ($data['client_secret'] ?? '')) !== '' ? ['client_secret' => trim($data['client_secret'])] : []);
        Cache::forget('sharepoint-token-'.$connection?->id);

        return AuditLog::actingAs($actor, fn () => $connection ? tap($connection)->update($values) : SharePointConnection::create($values + ['institution_id' => $institution->id, 'created_by_id' => $actor->id]));
    }
}
