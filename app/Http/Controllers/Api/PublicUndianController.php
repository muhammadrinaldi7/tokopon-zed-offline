<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class PublicUndianController extends Controller
{
    private const CONFIG_ID = 'main';
    private const CHUNK_SIZE = 200;

    public function handle(Request $request): JsonResponse
    {
        $action = trim((string) $request->query('action', 'ping'));

        if ($action === 'ping') {
            return $this->respond([
                'ok' => true,
                'time' => now()->toIso8601String(),
            ]);
        }

        try {
            return match ($action) {
                'versions' => $this->handleVersions(),
                'full' => $this->handleFull(),
                'config' => $this->handleConfig(),
                'participants' => $this->handleParticipants(),
                'winners' => $this->handleWinners(),
                'seed' => $this->handleSeed($request),
                'save_config' => $this->handleSaveConfig($request),
                'append_participants' => $this->handleAppendParticipants($request),
                'replace_participants' => $this->handleReplaceParticipants($request),
                'update_participant_status' => $this->handleUpdateParticipantStatus($request),
                'delete_participant' => $this->handleDeleteParticipant($request),
                'record_winner' => $this->handleRecordWinner($request),
                'redraw_winner' => $this->handleRedrawWinner($request),
                'rename_prize_winners' => $this->handleRenamePrizeWinners($request),
                'reset_session' => $this->handleResetSession(),
                'reset_all' => $this->handleResetAll($request),
                default => $this->respond([
                    'ok' => false,
                    'error' => 'Unknown action: ' . $action,
                ], 400),
            };
        } catch (InvalidJsonBodyException $e) {
            return $this->respond([
                'ok' => false,
                'error' => $e->getMessage(),
            ], 400);
        } catch (Throwable $e) {
            return $this->respond([
                'ok' => false,
                'error' => 'Database error',
                'detail' => $e->getMessage(),
            ], 500);
        }
    }

    private function handleVersions(): JsonResponse
    {
        $versions = $this->getVersionsRow();
        if (!$versions) {
            return $this->respond([
                'ok' => true,
                'exists' => false,
                'configVersion' => 0,
                'participantsVersion' => 0,
                'winnersVersion' => 0,
            ]);
        }

        return $this->respond(array_merge(['ok' => true, 'exists' => true], $versions));
    }

    private function handleFull(): JsonResponse
    {
        $cfg = DB::table('undian_config')
            ->select('prizes', 'active_prize_id', 'settings', 'config_version', 'participants_version', 'winners_version')
            ->where('id', self::CONFIG_ID)
            ->first();

        if (!$cfg) {
            return $this->respond([
                'ok' => true,
                'exists' => false,
                'configVersion' => 0,
                'participantsVersion' => 0,
                'winnersVersion' => 0,
            ]);
        }

        return $this->respond([
            'ok' => true,
            'exists' => true,
            'configVersion' => (int) $cfg->config_version,
            'participantsVersion' => (int) $cfg->participants_version,
            'winnersVersion' => (int) $cfg->winners_version,
            'prizes' => $this->decodeJsonArray((string) $cfg->prizes),
            'activePrizeId' => (string) $cfg->active_prize_id,
            'settings' => $this->decodeJsonObject((string) $cfg->settings),
            'participants' => $this->fetchParticipantsList(),
            'winners' => $this->fetchWinnersList(),
        ]);
    }

    private function handleConfig(): JsonResponse
    {
        $cfg = DB::table('undian_config')
            ->select('prizes', 'active_prize_id', 'settings', 'config_version')
            ->where('id', self::CONFIG_ID)
            ->first();

        if (!$cfg) {
            return $this->respond([
                'ok' => true,
                'exists' => false,
                'configVersion' => 0,
            ]);
        }

        return $this->respond([
            'ok' => true,
            'exists' => true,
            'configVersion' => (int) $cfg->config_version,
            'prizes' => $this->decodeJsonArray((string) $cfg->prizes),
            'activePrizeId' => (string) $cfg->active_prize_id,
            'settings' => $this->decodeJsonObject((string) $cfg->settings),
        ]);
    }

    private function handleParticipants(): JsonResponse
    {
        $versions = $this->getVersionsRow();

        return $this->respond([
            'ok' => true,
            'participantsVersion' => $versions['participantsVersion'] ?? 0,
            'participants' => $this->fetchParticipantsList(),
        ]);
    }

    private function handleWinners(): JsonResponse
    {
        $versions = $this->getVersionsRow();

        return $this->respond([
            'ok' => true,
            'winnersVersion' => $versions['winnersVersion'] ?? 0,
            'winners' => $this->fetchWinnersList(),
        ]);
    }

    private function handleSeed(Request $request): JsonResponse
    {
        $body = $this->readJsonBody($request);

        $result = DB::transaction(function () use ($body): array {
            $existing = $this->getVersionsRow();
            if ($existing) {
                return array_merge(['ok' => true, 'seeded' => false], $existing);
            }

            $prizesJson = $this->encodeJson(is_array($body['prizes'] ?? null) ? $body['prizes'] : []);
            $settingsJson = $this->encodeJson(
                is_array($body['settings'] ?? null) && !empty($body['settings'])
                    ? $body['settings']
                    : new \stdClass()
            );
            $activePrizeId = (string) ($body['activePrizeId'] ?? '');

            DB::table('undian_config')->insert([
                'id' => self::CONFIG_ID,
                'prizes' => $prizesJson,
                'active_prize_id' => $activePrizeId,
                'settings' => $settingsJson,
                'config_version' => 1,
                'participants_version' => 1,
                'winners_version' => 1,
            ]);

            $this->upsertParticipantsBatch(is_array($body['participants'] ?? null) ? $body['participants'] : [], 0);
            $this->upsertWinnersBatch(is_array($body['winners'] ?? null) ? $body['winners'] : []);

            return [
                'ok' => true,
                'seeded' => true,
                'configVersion' => 1,
                'participantsVersion' => 1,
                'winnersVersion' => 1,
            ];
        });

        return $this->respond($result);
    }

    private function handleSaveConfig(Request $request): JsonResponse
    {
        $body = $this->readJsonBody($request);
        $prizesJson = $this->encodeJson(is_array($body['prizes'] ?? null) ? $body['prizes'] : []);
        $settingsJson = $this->encodeJson(
            is_array($body['settings'] ?? null) && !empty($body['settings'])
                ? $body['settings']
                : new \stdClass()
        );
        $activePrizeId = (string) ($body['activePrizeId'] ?? '');

        $versions = DB::transaction(function () use ($prizesJson, $activePrizeId, $settingsJson): array {
            $exists = DB::table('undian_config')->where('id', self::CONFIG_ID)->exists();
            if (!$exists) {
                DB::table('undian_config')->insert([
                    'id' => self::CONFIG_ID,
                    'prizes' => $prizesJson,
                    'active_prize_id' => $activePrizeId,
                    'settings' => $settingsJson,
                    'config_version' => 1,
                    'participants_version' => 1,
                    'winners_version' => 1,
                ]);
            } else {
                DB::table('undian_config')
                    ->where('id', self::CONFIG_ID)
                    ->update([
                        'prizes' => $prizesJson,
                        'active_prize_id' => $activePrizeId,
                        'settings' => $settingsJson,
                        'config_version' => DB::raw('config_version + 1'),
                    ]);
            }

            return $this->getVersionsRow() ?? [];
        });

        return $this->respond(array_merge(['ok' => true], $versions));
    }

    private function handleAppendParticipants(Request $request): JsonResponse
    {
        $body = $this->readJsonBody($request);
        $extra = is_array($body['participants'] ?? null) ? $body['participants'] : [];
        $startOrder = (int) ($body['startOrder'] ?? 0);
        $autoNumber = (bool) ($body['autoNumber'] ?? false);

        $result = DB::transaction(function () use ($extra, $startOrder, $autoNumber): array {
            $this->ensureMainConfigRow();
            // Serialize concurrent registrations across multiple laptops
            DB::table('undian_config')->where('id', self::CONFIG_ID)->lockForUpdate()->first();

            $existingRows = DB::table('undian_participants')
                ->select('nokedatangan', 'sort_order')
                ->get();

            $maxNumber = 0;
            $maxOrder = -1;
            foreach ($existingRows as $row) {
                $trimmedNo = trim((string) ($row->nokedatangan ?? ''));
                if ($trimmedNo !== '' && preg_match('/^\d+$/', $trimmedNo)) {
                    $num = (int) $trimmedNo;
                    if ($num > $maxNumber) {
                        $maxNumber = $num;
                    }
                }
                $order = (int) ($row->sort_order ?? 0);
                if ($order > $maxOrder) {
                    $maxOrder = $order;
                }
            }

            $normalized = [];
            $assigned = [];
            foreach ($extra as $p) {
                if (!is_array($p) || empty($p['id'])) {
                    continue;
                }

                $rawNo = trim((string) ($p['nokedatangan'] ?? ''));
                if ($autoNumber || $rawNo === '') {
                    $maxNumber++;
                    $p['nokedatangan'] = str_pad((string) $maxNumber, 3, '0', STR_PAD_LEFT);
                } elseif (preg_match('/^\d+$/', $rawNo)) {
                    $p['nokedatangan'] = $rawNo;
                    $maxNumber = max($maxNumber, (int) $rawNo);
                } else {
                    $p['nokedatangan'] = $rawNo;
                }

                if (trim((string) ($p['nama'] ?? '')) === '') {
                    $p['nama'] = 'Peserta ' . $p['nokedatangan'];
                }

                $normalized[] = $p;
                $assigned[] = [
                    'id' => (string) $p['id'],
                    'nokedatangan' => (string) $p['nokedatangan'],
                ];
            }

            $effectiveStartOrder = max($startOrder, $maxOrder + 1);
            $this->upsertParticipantsBatch($normalized, $effectiveStartOrder);
            $versions = $this->bumpVersions(false, true, false);

            return array_merge(['ok' => true, 'assigned' => $assigned], $versions);
        });

        return $this->respond($result);
    }

    private function handleReplaceParticipants(Request $request): JsonResponse
    {
        $body = $this->readJsonBody($request);
        $next = is_array($body['participants'] ?? null) ? $body['participants'] : [];

        $versions = DB::transaction(function () use ($next): array {
            DB::table('undian_winners')->delete();
            DB::table('undian_participants')->delete();
            $this->upsertParticipantsBatch($next, 0);
            return $this->bumpVersions(false, true, true);
        });

        return $this->respond(array_merge(['ok' => true], $versions));
    }

    private function handleUpdateParticipantStatus(Request $request): JsonResponse
    {
        $body = $this->readJsonBody($request);
        $id = (string) ($body['id'] ?? '');
        $status = (string) ($body['status'] ?? 'eligible');
        $wonPrizeId = ($status === 'won' && !empty($body['wonPrizeId'])) ? (string) $body['wonPrizeId'] : null;
        $wonAt = ($status === 'won' && !empty($body['wonAt'])) ? (string) $body['wonAt'] : null;

        $versions = DB::transaction(function () use ($id, $status, $wonPrizeId, $wonAt): array {
            DB::table('undian_participants')
                ->where('id', $id)
                ->update([
                    'status' => $status,
                    'won_prize_id' => $wonPrizeId,
                    'won_at' => $wonAt,
                ]);
            return $this->bumpVersions(false, true, false);
        });

        return $this->respond(array_merge(['ok' => true], $versions));
    }

    private function handleDeleteParticipant(Request $request): JsonResponse
    {
        $body = $this->readJsonBody($request);
        $id = (string) ($body['id'] ?? '');

        $versions = DB::transaction(function () use ($id): array {
            DB::table('undian_participants')->where('id', $id)->delete();
            return $this->bumpVersions(false, true, false);
        });

        return $this->respond(array_merge(['ok' => true], $versions));
    }

    private function handleRecordWinner(Request $request): JsonResponse
    {
        $body = $this->readJsonBody($request);
        $participantId = (string) ($body['participantId'] ?? '');
        $record = is_array($body['record'] ?? null) ? $body['record'] : [];

        $versions = DB::transaction(function () use ($participantId, $record): array {
            DB::table('undian_participants')
                ->where('id', $participantId)
                ->update([
                    'status' => 'won',
                    'won_prize_id' => (string) ($record['prizeId'] ?? ''),
                    'won_at' => (string) ($record['wonAt'] ?? now()->toIso8601String()),
                ]);
            if (!empty($record)) {
                $this->upsertWinnersBatch([$record]);
            }
            return $this->bumpVersions(false, true, true);
        });

        return $this->respond(array_merge(['ok' => true], $versions));
    }

    private function handleRedrawWinner(Request $request): JsonResponse
    {
        $body = $this->readJsonBody($request);
        $winnerId = (string) ($body['winnerId'] ?? '');
        $participantId = (string) ($body['participantId'] ?? '');
        $nextStatus = (string) ($body['nextStatus'] ?? 'disqualified');

        $versions = DB::transaction(function () use ($winnerId, $participantId, $nextStatus): array {
            DB::table('undian_winners')
                ->where('id', $winnerId)
                ->update(['status' => 'redrawn']);

            DB::table('undian_participants')
                ->where('id', $participantId)
                ->update([
                    'status' => $nextStatus,
                    'won_prize_id' => null,
                    'won_at' => null,
                ]);

            return $this->bumpVersions(false, true, true);
        });

        return $this->respond(array_merge(['ok' => true], $versions));
    }

    private function handleRenamePrizeWinners(Request $request): JsonResponse
    {
        $body = $this->readJsonBody($request);
        $prizeId = (string) ($body['prizeId'] ?? '');
        $prizeName = (string) ($body['prizeName'] ?? '');

        $versions = DB::transaction(function () use ($prizeId, $prizeName): array {
            DB::table('undian_winners')
                ->where('prize_id', $prizeId)
                ->update(['prize_name' => $prizeName]);
            return $this->bumpVersions(false, false, true);
        });

        return $this->respond(array_merge(['ok' => true], $versions));
    }

    private function handleResetSession(): JsonResponse
    {
        $versions = DB::transaction(function (): array {
            DB::table('undian_winners')->delete();
            DB::table('undian_participants')->update([
                'status' => 'eligible',
                'won_prize_id' => null,
                'won_at' => null,
            ]);
            return $this->bumpVersions(false, true, true);
        });

        return $this->respond(array_merge(['ok' => true], $versions));
    }

    private function handleResetAll(Request $request): JsonResponse
    {
        $body = $this->readJsonBody($request);
        $prizesJson = $this->encodeJson(is_array($body['prizes'] ?? null) ? $body['prizes'] : []);
        $settingsJson = $this->encodeJson(
            is_array($body['settings'] ?? null) && !empty($body['settings'])
                ? $body['settings']
                : new \stdClass()
        );
        $activePrizeId = (string) ($body['activePrizeId'] ?? '');

        $versions = DB::transaction(function () use ($body, $prizesJson, $activePrizeId, $settingsJson): array {
            DB::table('undian_winners')->delete();
            DB::table('undian_participants')->delete();

            $exists = DB::table('undian_config')->where('id', self::CONFIG_ID)->exists();
            if (!$exists) {
                DB::table('undian_config')->insert([
                    'id' => self::CONFIG_ID,
                    'prizes' => $prizesJson,
                    'active_prize_id' => $activePrizeId,
                    'settings' => $settingsJson,
                    'config_version' => 1,
                    'participants_version' => 1,
                    'winners_version' => 1,
                ]);
            } else {
                DB::table('undian_config')
                    ->where('id', self::CONFIG_ID)
                    ->update([
                        'prizes' => $prizesJson,
                        'active_prize_id' => $activePrizeId,
                        'settings' => $settingsJson,
                        'config_version' => DB::raw('config_version + 1'),
                        'participants_version' => DB::raw('participants_version + 1'),
                        'winners_version' => DB::raw('winners_version + 1'),
                    ]);
            }

            $this->upsertParticipantsBatch(is_array($body['participants'] ?? null) ? $body['participants'] : [], 0);
            $this->upsertWinnersBatch(is_array($body['winners'] ?? null) ? $body['winners'] : []);

            return $this->getVersionsRow() ?? [];
        });

        return $this->respond(array_merge(['ok' => true], $versions));
    }

    private function respond(array $data, int $status = 200): JsonResponse
    {
        return response()
            ->json($data, $status, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache');
    }

    /**
     * Parse raw JSON body even when sent as Content-Type: text/plain;charset=UTF-8.
     */
    private function readJsonBody(Request $request): array
    {
        $raw = trim((string) $request->getContent());
        if ($raw === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new InvalidJsonBodyException('Invalid JSON body');
        }

        return $decoded;
    }

    private function encodeJson(mixed $value): string
    {
        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return $encoded !== false ? $encoded : '[]';
    }

    private function decodeJsonArray(string $json): array
    {
        $decoded = json_decode($json, true);
        return is_array($decoded) ? $decoded : [];
    }

    private function decodeJsonObject(string $json): array|\stdClass
    {
        $decoded = json_decode($json, true);
        if (!is_array($decoded) || empty($decoded)) {
            return new \stdClass();
        }
        return $decoded;
    }

    private function getVersionsRow(): ?array
    {
        $row = DB::table('undian_config')
            ->select('config_version', 'participants_version', 'winners_version')
            ->where('id', self::CONFIG_ID)
            ->first();

        if (!$row) {
            return null;
        }

        return [
            'configVersion' => (int) $row->config_version,
            'participantsVersion' => (int) $row->participants_version,
            'winnersVersion' => (int) $row->winners_version,
        ];
    }

    private function ensureMainConfigRow(): void
    {
        DB::table('undian_config')->insertOrIgnore([
            'id' => self::CONFIG_ID,
            'prizes' => '[]',
            'active_prize_id' => '',
            'settings' => '{}',
            'config_version' => 1,
            'participants_version' => 1,
            'winners_version' => 1,
        ]);
    }

    private function bumpVersions(bool $config, bool $participants, bool $winners): array
    {
        $this->ensureMainConfigRow();

        $updates = [];
        if ($config) {
            $updates['config_version'] = DB::raw('config_version + 1');
        }
        if ($participants) {
            $updates['participants_version'] = DB::raw('participants_version + 1');
        }
        if ($winners) {
            $updates['winners_version'] = DB::raw('winners_version + 1');
        }

        if (!empty($updates)) {
            DB::table('undian_config')
                ->where('id', self::CONFIG_ID)
                ->update($updates);
        }

        return $this->getVersionsRow() ?? [
            'configVersion' => 1,
            'participantsVersion' => 1,
            'winnersVersion' => 1,
        ];
    }

    private function fetchParticipantsList(): array
    {
        $rows = DB::table('undian_participants')
            ->select('id', 'nokedatangan', 'nama', 'nohp', 'status', 'won_prize_id', 'won_at')
            ->orderBy('sort_order', 'asc')
            ->orderBy('created_at', 'asc')
            ->get();

        $out = [];
        foreach ($rows as $row) {
            $item = [
                'id' => (string) $row->id,
                'nokedatangan' => (string) $row->nokedatangan,
                'nama' => (string) $row->nama,
                'nohp' => (string) ($row->nohp ?? ''),
                'status' => (string) $row->status,
            ];
            if (!empty($row->won_prize_id)) {
                $item['wonPrizeId'] = (string) $row->won_prize_id;
            }
            if (!empty($row->won_at)) {
                $item['wonAt'] = (string) $row->won_at;
            }
            $out[] = $item;
        }

        return $out;
    }

    private function fetchWinnersList(): array
    {
        $rows = DB::table('undian_winners')
            ->select('id', 'prize_id', 'prize_name', 'unit_index', 'participant_id', 'nokedatangan', 'nama', 'nohp', 'won_at', 'status')
            ->orderBy('won_at', 'asc')
            ->get();

        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'id' => (string) $row->id,
                'prizeId' => (string) $row->prize_id,
                'prizeName' => (string) $row->prize_name,
                'unitIndex' => (int) $row->unit_index,
                'participantId' => (string) $row->participant_id,
                'nokedatangan' => (string) $row->nokedatangan,
                'nama' => (string) $row->nama,
                'nohp' => (string) ($row->nohp ?? ''),
                'wonAt' => (string) $row->won_at,
                'status' => (string) $row->status,
            ];
        }

        return $out;
    }

    private function upsertParticipantsBatch(array $participants, int $startOrder = 0): void
    {
        if (empty($participants)) {
            return;
        }

        $rows = [];
        foreach ($participants as $idx => $p) {
            if (!is_array($p) || empty($p['id'])) {
                continue;
            }
            $rows[] = [
                'id' => (string) $p['id'],
                'nokedatangan' => (string) ($p['nokedatangan'] ?? ''),
                'nama' => (string) ($p['nama'] ?? ''),
                'nohp' => (string) ($p['nohp'] ?? ''),
                'status' => (string) ($p['status'] ?? 'eligible'),
                'won_prize_id' => isset($p['wonPrizeId']) && $p['wonPrizeId'] !== '' ? (string) $p['wonPrizeId'] : null,
                'won_at' => isset($p['wonAt']) && $p['wonAt'] !== '' ? (string) $p['wonAt'] : null,
                'sort_order' => $startOrder + (int) $idx,
            ];
        }

        foreach (array_chunk($rows, self::CHUNK_SIZE) as $chunk) {
            DB::table('undian_participants')->upsert(
                $chunk,
                ['id'],
                ['nokedatangan', 'nama', 'nohp', 'status', 'won_prize_id', 'won_at', 'sort_order']
            );
        }
    }

    private function upsertWinnersBatch(array $winners): void
    {
        if (empty($winners)) {
            return;
        }

        $rows = [];
        foreach ($winners as $w) {
            if (!is_array($w) || empty($w['id'])) {
                continue;
            }
            $rows[] = [
                'id' => (string) $w['id'],
                'prize_id' => (string) ($w['prizeId'] ?? ''),
                'prize_name' => (string) ($w['prizeName'] ?? ''),
                'unit_index' => (int) ($w['unitIndex'] ?? 1),
                'participant_id' => (string) ($w['participantId'] ?? ''),
                'nokedatangan' => (string) ($w['nokedatangan'] ?? ''),
                'nama' => (string) ($w['nama'] ?? ''),
                'nohp' => (string) ($w['nohp'] ?? ''),
                'won_at' => (string) ($w['wonAt'] ?? now()->toIso8601String()),
                'status' => (string) ($w['status'] ?? 'valid'),
            ];
        }

        foreach (array_chunk($rows, self::CHUNK_SIZE) as $chunk) {
            DB::table('undian_winners')->upsert(
                $chunk,
                ['id'],
                ['prize_id', 'prize_name', 'unit_index', 'participant_id', 'nokedatangan', 'nama', 'nohp', 'won_at', 'status']
            );
        }
    }
}

class InvalidJsonBodyException extends \RuntimeException
{
}
