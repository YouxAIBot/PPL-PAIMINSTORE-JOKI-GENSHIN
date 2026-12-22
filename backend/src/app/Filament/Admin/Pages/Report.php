<?php

namespace App\Filament\Admin\Pages;

use App\Services\Report\WeeklyReport;
use Filament\Pages\Page;
use Filament\Panel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Url;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

class Report extends Page
{
    protected static ?string $title = 'Laporan Keuangan Mingguan';

    protected static ?string $slug = 'laporan-keuangan';

    protected static ?string $navigationLabel = 'Laporan Keuangan Mingguan';

    protected static string $view = 'filament.admin.pages.report';

    protected static string $layout = 'filament.admin.layouts.shell';

    /** Tanggal mana saja di minggu yang dilihat. Kosong berarti minggu ini. */
    #[Url]
    public string $minggu = '';

    public static function routes(Panel $panel): void
    {
        parent::routes($panel);

        Route::get(static::getRoutePath().'/export', fn (Request $request) => static::xlsxResponse(static::fromRequest($request)))
            ->name('laporan-keuangan.export');

        Route::get(static::getRoutePath().'/pdf', fn (Request $request) => view('filament.admin.pages.report-print', [
            'report' => static::fromRequest($request),
        ]))->name('laporan-keuangan.pdf');
    }

    public function getHeading(): string
    {
        return '';
    }

    public function getSubheading(): ?string
    {
        return null;
    }

    public function shiftWeek(int $weeks): void
    {
        $this->minggu = $this->report()->start->copy()->addWeeks($weeks)->toDateString();
    }

    public function report(): WeeklyReport
    {
        return new WeeklyReport($this->minggu);
    }

    private static function fromRequest(Request $request): WeeklyReport
    {
        return new WeeklyReport((string) $request->query('minggu', ''));
    }

    private static function xlsxResponse(WeeklyReport $report): void
    {
        $rows = $report->payments();
        $counts = $report->counts();

        $writer = new Writer();
        $writer->openToBrowser('laporan-paiminstore-'.$report->start->format('Y-m-d').'.xlsx');
        $writer->addRow(Row::fromValues(['Laporan Keuangan Mingguan Paiminstore']));
        $writer->addRow(Row::fromValues(['Periode', $report->start->translatedFormat('d M Y').' - '.$report->end->translatedFormat('d M Y')]));
        $writer->addRow(Row::fromValues(['Pendapatan Bersih', $report->revenue()]));
        $writer->addRow(Row::fromValues(['Transaksi Sukses', $counts['success']]));
        $writer->addRow(Row::fromValues(['Transaksi Gagal', $counts['failed']]));
        $writer->addRow(Row::fromValues(['Transaksi Refund', $counts['refunded']]));
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValues(['Jenis Joki', 'Transaksi', 'Pendapatan Bersih']));

        foreach ($report->breakdown() as $name => $item) {
            $writer->addRow(Row::fromValues([$name, $item['count'], $item['revenue']]));
        }

        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValues(['No. Order', 'Pengguna', 'Paket', 'Nominal', 'Refund', 'Dibayar']));

        foreach ($rows as $payment) {
            $writer->addRow(Row::fromValues([
                $payment->order?->order_no,
                $payment->order?->user?->name,
                $payment->order?->display_name,
                (float) $payment->amount,
                (float) $payment->refunded_amount,
                $payment->paid_at?->format('Y-m-d H:i'),
            ]));
        }

        $writer->close();
    }
}
