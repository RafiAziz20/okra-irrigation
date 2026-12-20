<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DeviceCommand;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DeviceCommandController extends Controller
{
    private function authorizeBridge(Request $request): ?JsonResponse
    {
        if (!in_array($request->ip(), ['127.0.0.1', '::1'], true)) {
            return response()->json(['message' => 'Forbidden: loopback only'], 403);
        }

        $expected = (string) config('okra.bridge_token', '');
        if ($expected === '') {
            return response()->json(['message' => 'Bridge token not configured'], 503);
        }

        $provided = (string) $request->header('X-Bridge-Token', '');
        if (!hash_equals($expected, $provided)) {
            return response()->json(['message' => 'Invalid bridge token'], 403);
        }

        return null;
    }

    public function pending(Request $request): JsonResponse
    {
        if ($denied = $this->authorizeBridge($request)) {
            return $denied;
        }

        $deviceId = (string) $request->query('device_id', 'okra-tpst-01');
        $limit = max(1, min(20, (int) $request->query('limit', 10)));
        $now = now();

        // Kedaluwarsakan antrean lama agar perintah tidak dieksekusi tertunda
        DeviceCommand::where('device_id', $deviceId)
            ->where('status', 'pending')
            ->where('created_at', '<', $now->copy()->subSeconds(60))
            ->update([
                'status' => 'failed',
                'note' => 'Kedaluwarsa (>60 dtk belum terkirim)',
                'failed_at' => $now,
                'updated_at' => $now,
            ]);

        DeviceCommand::where('device_id', $deviceId)
            ->where('status', 'processing')
            ->where('updated_at', '<', $now->copy()->subSeconds(30))
            ->update([
                'status' => 'failed',
                'note' => 'Timeout saat publish ke MQTT broker',
                'failed_at' => $now,
                'updated_at' => $now,
            ]);

        $commands = DB::transaction(function () use ($deviceId, $limit, $now) {
            $rows = DeviceCommand::where('device_id', $deviceId)
                ->where('status', 'pending')
                ->orderBy('id')
                ->limit($limit)
                ->lockForUpdate()
                ->get();

            if ($rows->isEmpty()) {
                return collect();
            }

            DeviceCommand::whereIn('id', $rows->pluck('id'))->update([
                'status' => 'processing',
                'updated_at' => $now,
            ]);

            return $rows;
        });

        return response()->json([
            'commands' => $commands->map(fn (DeviceCommand $row) => [
                'id' => $row->id,
                'device_id' => $row->device_id,
                'cmd' => $row->cmd,
                'payload' => $row->payload_json,
                'created_at' => optional($row->created_at)->toIso8601String(),
            ])->values()->all(),
        ]);
    }

    public function ack(Request $request, int $id): JsonResponse
    {
        if ($denied = $this->authorizeBridge($request)) {
            return $denied;
        }

        $validated = $request->validate([
            'status' => ['required', 'in:sent,failed'],
            'error' => ['nullable', 'string', 'max:255'],
        ]);

        $command = DeviceCommand::find($id);
        if (!$command) {
            return response()->json(['message' => 'Command not found'], 404);
        }

        if ($command->status === 'sent') {
            return response()->json([
                'id' => $command->id,
                'status' => $command->status,
                'already_acked' => true,
            ]);
        }

        $now = now();
        if ($validated['status'] === 'sent') {
            $command->status = 'sent';
            $command->sent_at = $now;
        } else {
            $command->status = 'failed';
            $command->failed_at = $now;
            $errMsg = trim((string) ($validated['error'] ?? 'Gagal publish ke MQTT broker'));
            $command->note = mb_substr($errMsg, 0, 255);
        }
        $command->save();

        return response()->json([
            'id' => $command->id,
            'status' => $command->status,
        ]);
    }
}
