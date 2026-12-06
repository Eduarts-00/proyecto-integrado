<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * ============================================================================
 * MODELO ELOQUENT: Medication (Tabla 'medicamentos')
 * ============================================================================
 * Representa cada especialidad farmacéutica del catálogo (código de barras EAN,
 * nombre comercial, principio activo, laboratorio, precio y condición de venta
 * libre OTC o Receta Retenida ISP). Calcula dinámicamente su stock en Vitrina y Bodega.
 */
class Medication extends Model
{
    use HasFactory;

    private const PHOTO_SUFFIXES = ['.webp', '.png', '.jpg', '.jpeg', '-referencial.webp'];

    public const CARE_CATEGORIES = [
        'Shampoo', 'Acondicionador', 'Cuidado infantil', 'Higiene personal',
        'Cuidado corporal', 'Cuidado facial', 'Maquillaje', 'Protección solar',
    ];

    /* ------------------------------------------------------------------------
     * BLOQUE 1: Configuración de Tabla, Campos y Conversión de Tipos de Datos
     * ------------------------------------------------------------------------ */
    protected $table = 'medicamentos';

    protected $primaryKey = 'id_medicamento';

    protected $fillable = [
        'codigo_barras',
        'nombre_comercial',
        'principio_activo',
        'laboratorio',
        'categoria',
        'es_medicamento',
        'precio_unitario',
        'requiere_receta',
        'tipo_controlado',
        'stock_minimo',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'precio_unitario' => 'float',
            'es_medicamento' => 'boolean',
            'requiere_receta' => 'boolean',
            'tipo_controlado' => 'boolean',
            'stock_minimo' => 'integer',
            'activo' => 'boolean',
        ];
    }

    /* ------------------------------------------------------------------------
     * BLOQUE 2: Relaciones con Lotes Físicos (1:N) y Vademécum de Convenios (N:M)
     * ------------------------------------------------------------------------ */
    public function lotes(): HasMany
    {
        return $this->hasMany(Batch::class, 'id_medicamento', 'id_medicamento');
    }

    public function convenios(): BelongsToMany
    {
        return $this->belongsToMany(
            HealthAgreement::class,
            'convenio_medicamento',
            'id_medicamento',
            'id_convenio',
            'id_medicamento',
            'id_convenio'
        )->withPivot(['porcentaje_especifico', 'activo'])
            ->wherePivot('activo', true)
            ->withTimestamps();
    }

    /* ------------------------------------------------------------------------
     * BLOQUE 3: Accesores de Cálculo de Stock Activo (Vitrina, Bodega y Total)
     * Solo suma lotes activos (no dados de baja sanitaria) y con cantidad > 0.
     * ------------------------------------------------------------------------ */
    public function getBarcodeAttribute(): string
    {
        return $this->codigo_barras;
    }

    public function getImagenCatalogoAttribute(): ?string
    {
        $barcode = (string) $this->codigo_barras;
        if (! preg_match('/\A[0-9A-Za-z-]+\z/', $barcode)) {
            return null;
        }

        $catalogDisk = (string) config('filesystems.catalog_disk', 'catalog_local');

        // 1. Si se configuró almacenamiento en la nube (ej. Amazon S3 en AWS), consultar primero allí
        if ($catalogDisk !== 'catalog_local') {
            $storage = Storage::disk($catalogDisk);
            foreach (self::PHOTO_SUFFIXES as $suffix) {
                $remotePath = 'catalogo/fotos/'.$barcode.$suffix;
                if ($storage->exists($remotePath)) {
                    return $storage->url($remotePath);
                }
            }
        }

        // 2. Respaldo / modo local sobre las fotografías incluidas en public/catalogo/fotos
        foreach (self::PHOTO_SUFFIXES as $suffix) {
            $path = 'catalogo/fotos/'.$barcode.$suffix;
            $fullPath = public_path($path);
            if (is_file($fullPath)) {
                $mtime = @filemtime($fullPath) ?: time();

                return asset($path).'?v='.$mtime;
            }
        }

        return null;
    }

    /**
     * Guarda o reemplaza la fotografía del producto en el disco configurado (local o Amazon S3).
     */
    public function saveCatalogImage(UploadedFile $file): string
    {
        $barcode = (string) $this->codigo_barras;
        if (! preg_match('/\A[0-9A-Za-z-]+\z/', $barcode)) {
            throw new RuntimeException('Código de barras inválido para almacenar la imagen.');
        }

        $this->removeCatalogImage();

        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'webp');
        if (! in_array($ext, ['webp', 'png', 'jpg', 'jpeg'], true)) {
            $ext = 'jpg';
        }

        $filename = $barcode.'.'.$ext;
        $catalogDisk = (string) config('filesystems.catalog_disk', 'catalog_local');

        if ($catalogDisk !== 'catalog_local') {
            Storage::disk($catalogDisk)->putFileAs('catalogo/fotos', $file, $filename, ['visibility' => 'public']);

            return 'catalogo/fotos/'.$filename;
        }

        $dir = public_path('catalogo/fotos');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $file->move($dir, $filename);

        return 'catalogo/fotos/'.$filename;
    }

    /**
     * Elimina cualquier fotografía existente asociada al código de barras del producto.
     */
    public function removeCatalogImage(): void
    {
        $barcode = (string) $this->codigo_barras;
        if (! preg_match('/\A[0-9A-Za-z-]+\z/', $barcode)) {
            return;
        }

        $catalogDisk = (string) config('filesystems.catalog_disk', 'catalog_local');
        if ($catalogDisk !== 'catalog_local') {
            $storage = Storage::disk($catalogDisk);
            foreach (self::PHOTO_SUFFIXES as $suffix) {
                $remotePath = 'catalogo/fotos/'.$barcode.$suffix;
                if ($storage->exists($remotePath)) {
                    $storage->delete($remotePath);
                }
            }
        }

        foreach (self::PHOTO_SUFFIXES as $suffix) {
            $fullPath = public_path('catalogo/fotos/'.$barcode.$suffix);
            if (is_file($fullPath)) {
                @unlink($fullPath);
            }
        }
    }

    public function getRequiresPrescriptionAttribute(): bool
    {
        return (bool) ($this->requiere_receta || $this->tipo_controlado);
    }

    public function getStockVitrinaAttribute(): int
    {
        if ($this->relationLoaded('lotes')) {
            return (int) $this->lotes
                ->filter(fn (Batch $lote) => $lote->activo
                    && $lote->ubicacion === 'VITRINA'
                    && $lote->cantidad > 0
                    && $lote->dias_restantes > 0)
                ->sum('cantidad');
        }

        return (int) $this->lotes()
            ->where('activo', true)
            ->where('ubicacion', 'VITRINA')
            ->where('cantidad', '>', 0)
            ->whereDate('fecha_vencimiento', '>', now()->toDateString())
            ->sum('cantidad');
    }

    public function getStockBodegaAttribute(): int
    {
        if ($this->relationLoaded('lotes')) {
            return (int) $this->lotes
                ->filter(fn (Batch $lote) => $lote->activo
                    && $lote->ubicacion === 'BODEGA'
                    && $lote->cantidad > 0
                    && $lote->dias_restantes > 0)
                ->sum('cantidad');
        }

        return (int) $this->lotes()
            ->where('activo', true)
            ->where('ubicacion', 'BODEGA')
            ->where('cantidad', '>', 0)
            ->whereDate('fecha_vencimiento', '>', now()->toDateString())
            ->sum('cantidad');
    }

    public function getStockTotalAttribute(): int
    {
        return $this->stock_vitrina + $this->stock_bodega;
    }

    /* ------------------------------------------------------------------------
     * BLOQUE 4: Alertas de Control de Stock Mínimo (Quiebre o Poco Stock)
     * ------------------------------------------------------------------------ */
    public function getUmbralStockBajoAttribute(): int
    {
        return max(15, (int) ($this->stock_minimo ?: 25));
    }

    public function getTieneStockBajoAttribute(): bool
    {
        if (! $this->activo) {
            return false;
        }

        return $this->stock_vitrina <= $this->umbral_stock_bajo;
    }

    public function getNivelStockAttribute(): string
    {
        $vitrina = $this->stock_vitrina;
        $bodega = $this->stock_bodega;
        $umbral = $this->umbral_stock_bajo;

        if ($vitrina <= 0 && $bodega <= 0) {
            return 'agotado';
        }

        if ($vitrina <= 0 && $bodega > 0) {
            return 'sin_vitrina';
        }

        if ($vitrina <= $umbral) {
            return 'bajo';
        }

        return 'optimo';
    }
}
