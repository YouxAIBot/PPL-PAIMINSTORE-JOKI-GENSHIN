<?php

use App\Http\Controllers\Api\V1\Order\InvoiceController;

it('menghasilkan PDF valid dengan xref dan teks invoice', function () {
    $method = new ReflectionMethod(InvoiceController::class, 'pdf');
    $method->setAccessible(true);
    $pdf = $method->invoke(new InvoiceController(), ['INVOICE', 'Nomor pesanan: PMS-1']);

    expect($pdf)->toStartWith('%PDF-1.4')
        ->and($pdf)->toContain('xref')
        ->and($pdf)->toContain('(INVOICE) Tj')
        ->and($pdf)->toContain('(Nomor pesanan: PMS-1) Tj');
});
