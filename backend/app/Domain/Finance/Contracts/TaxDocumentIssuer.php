<?php

namespace App\Domain\Finance\Contracts;

use App\Domain\Finance\Models\TaxDocument;
use App\Domain\Orders\Models\Order;

/**
 * Contrato para un emisor de boletas y facturas electrónicas (17.4).
 * No hay ninguna implementación: un adaptador se agrega solo cuando exista un proveedor
 * certificado ante el SII, con credenciales reales y pruebas en su ambiente de certificación.
 */
interface TaxDocumentIssuer
{
    /** Código del proveedor, por ejemplo el nombre del servicio de facturación. */
    public function code(): string;

    /** Emite el documento del pedido y devuelve el registro con folio y estado informados por el proveedor. */
    public function issue(Order $order, string $type): TaxDocument;

    /** Consulta el estado del documento en el proveedor (aceptado, rechazado, en proceso). */
    public function status(TaxDocument $document): string;
}
