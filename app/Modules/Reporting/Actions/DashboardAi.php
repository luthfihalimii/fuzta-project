<?php

namespace App\Modules\Reporting\Actions;

use App\Modules\Branches\Models\Branch;
use App\Modules\Reporting\Queries\DailySalesQuery;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

class DashboardAi
{
    private const UNAVAILABLE = 'Layanan AI belum tersedia. Coba lagi nanti.';

    public function __construct(private DailySalesQuery $sales) {}

    public function __invoke(array $input): array
    {
        $mode = $input['mode'];
        $today = CarbonImmutable::today('Asia/Jakarta');
        if ($mode === 'chat' && preg_match('/^(?:berapa )?omzet (?:pizza fr?uzta )?(hari|bulan) ini[?!.]*$/i', $input['message'], $match)) {
            $period = strtolower($match[1]);
            $from = $period === 'hari' ? $today : $today->startOfMonth();
            $summary = ($this->sales)($from, $today->endOfDay());
            $idr = number_format($summary['gross_sales'], 0, ',', '.');

            return ['answer' => "Omzet semua cabang $period ini (WIB) Rp $idr dari {$summary['order_count']} pesanan."];
        }

        $client = Http::acceptJson()->withoutRedirecting()->connectTimeout(3)->timeout(45);
        if ($mode === 'sentiment') {
            $url = config('services.ai.sentiment_url').'/sentiment/predict';
            $body = ['text' => $input['message']];
        } else {
            $key = (string) config('services.ai.key');
            abort_if(strlen($key) < 32, 503, self::UNAVAILABLE);
            $client->withHeaders(['X-API-Key' => $key]);
            $url = config('services.ai.url').'/'.$mode;
            $body = $mode === 'forecast'
                ? $this->history((int) $input['branch'], $today->subDay())
                : ['message' => $input['message']];
        }

        try {
            $response = $client->post($url, $body);
        } catch (ConnectionException) {
            abort(503, self::UNAVAILABLE);
        }

        if ($mode === 'sentiment' && $response->status() === 422) {
            throw ValidationException::withMessages(['message' => 'Masukkan ulasan berisi kata yang bisa dianalisis.']);
        }
        abort_unless($response->ok(), 503, self::UNAVAILABLE);

        if ($mode === 'forecast') {
            $days = $response->json('days');
            abort_unless(is_array($days) && array_is_list($days) && count($days) === 7, 503, self::UNAVAILABLE);
            $result = [];
            foreach ($days as $offset => $day) {
                $date = $today->addDays($offset)->toDateString();
                abort_unless(($day['date'] ?? null) === $date && is_int($day['idr'] ?? null) && $day['idr'] >= 0, 503, self::UNAVAILABLE);
                $result[] = ['date' => $date, 'idr' => $day['idr']];
            }

            return ['days' => $result];
        }

        if ($mode === 'sentiment') {
            $answer = match ($response->json('sentiment')) {
                'positive' => 'Positif',
                'neutral' => 'Netral',
                'negative' => 'Negatif',
                default => null,
            };
        } else {
            $answer = $response->json('success') === true ? $response->json('response') : null;
        }
        abort_unless(is_string($answer) && filled($answer), 503, self::UNAVAILABLE);

        return ['answer' => $answer];
    }

    private function history(int $branchId, CarbonImmutable $through): array
    {
        $code = Branch::where('is_active', true)->findOrFail($branchId)->code;
        $models = array_keys(config('services.ai.branches'), $code, true);
        if (count($models) !== 1) {
            throw ValidationException::withMessages(['branch' => 'Periksa pemetaan model untuk cabang ini.']);
        }
        $trend = $this->sales->trend($through, $branchId);
        $window = $models[0] === 'Karah' ? 28 : 7;
        // Zero-filled days before the first sale do not count as observed history.
        $observed = array_keys(array_filter(array_column($trend, 'order_count')));
        $start = count($trend) - $window;
        if (! $observed || min($observed) > $start || max($observed) < $start) {
            throw ValidationException::withMessages(['branch' => "Riwayat penjualan belum cukup untuk model $window hari."]);
        }

        return [
            'outlet' => 'Pizza Fuzta '.$models[0],
            'through' => $through->toDateString(),
            'sales' => array_column($trend, 'gross_sales'),
        ];
    }
}
