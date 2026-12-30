"use client";

import Image from "next/image";
import { useEffect, useMemo, useRef, useState } from "react";
import type { StockStatus, ProductDetail, Variant } from "@/lib/types";
import { mediaUrl } from "@/lib/format";
import { Price } from "@/components/ui/Price";
import { buttonClass } from "@/components/ui/Button";
import { useCart } from "@/components/cart/CartProvider";

/**
 * Galería + selector de variantes. El precio mostrado corresponde siempre a la
 * variante elegida. "Agregar al carrito" envía solo el SKU y la cantidad: el precio
 * lo calcula siempre el servidor.
 */
export function ProductView({ product }: { product: ProductDetail }) {
  const inStock = (v: Variant) => v.stock?.availability !== "out_of_stock";
  // Parte en la variante por defecto o, si está agotada, en la primera del mismo color que tenga stock
  const byDefault = product.variants.find((v) => v.is_default) ?? product.variants[0];
  const swatchAxis = product.options.find((o) => o.display === "swatch")?.code;
  const sameColor = (v: Variant, ref: Variant) => !swatchAxis || v.options[swatchAxis] === ref.options[swatchAxis];
  const initial = byDefault && !inStock(byDefault) ? (product.variants.find((v) => sameColor(v, byDefault) && inStock(v)) ?? byDefault) : byDefault;
  // Opciones que la persona eligió a mano: al cambiar de color se respetan aunque estén agotadas
  const [chosen, setChosen] = useState<string[]>([]);
  const [selected, setSelected] = useState<Record<string, string>>(initial?.options ?? {});

  const variant: Variant | undefined = useMemo(
    () =>
      product.variants.find((v) => product.options.every((axis) => v.options[axis.code] === selected[axis.code])),
    [product, selected],
  );

  /** ¿Existe alguna variante con este valor, manteniendo lo ya elegido en los otros ejes? */
  const isAvailable = (code: string, value: string) =>
    product.variants.some((v) =>
      product.options.every((axis) => (axis.code === code ? v.options[code] === value : v.options[axis.code] === selected[axis.code])),
    );

  /** La combinación con este valor (y lo ya elegido en los otros ejes) existe pero está agotada. */
  const isSoldOut = (code: string, value: string) => {
    // Un color solo se ve agotado si no queda ninguna de sus variantes
    if (code === swatchAxis) return !product.variants.some((v) => v.options[code] === value && inStock(v));
    const match = product.variants.find((v) =>
      product.options.every((axis) => (axis.code === code ? v.options[code] === value : v.options[axis.code] === selected[axis.code])),
    );
    return match?.stock?.availability === "out_of_stock";
  };

  const choose = (code: string, value: string) => {
    let next = { ...selected, [code]: value };
    // Si la combinación no existe, toma la primera variante que tenga el valor elegido
    if (!product.variants.some((v) => product.options.every((a) => v.options[a.code] === next[a.code]))) {
      const fallback = product.variants.find((v) => v.options[code] === value);
      if (fallback) next = { ...fallback.options };
    }
    // Si la talla no la eligió la persona, pasa a la primera con stock en este color
    const others = product.options.filter((a) => a.code !== code);
    const current = product.variants.find((v) => product.options.every((a) => v.options[a.code] === next[a.code]));
    if (current && !inStock(current) && !others.some((a) => chosen.includes(a.code))) {
      const available = product.variants.find((v) => v.options[code] === value && inStock(v));
      if (available) next = { ...available.options };
    }
    setChosen((c) => [...new Set([...c, code])]);
    setSelected(next);
  };

  const { add } = useCart();
  const [adding, setAdding] = useState(false);
  const soldOut = variant?.stock?.availability === "out_of_stock";
  const canBuy = Boolean(variant && variant.price && !soldOut);
  const buyLabel = !variant ? "Combinación no disponible" : soldOut ? "Agotado" : !variant.price ? "Sin precio" : adding ? "Agregando…" : "Agregar al carrito";
  const addToCart = async () => {
    if (!variant || !canBuy) return;
    setAdding(true);
    await add(variant.sku, 1);
    setAdding(false);
  };

  const images = useMemo(() => imagesFor(product, variant ?? initial), [product, variant, initial]);
  const [zoomed, setZoomed] = useState<number | null>(null);

  return (
    <div className="grid gap-8 lg:grid-cols-[1.55fr_1fr] lg:gap-14 xl:gap-20">
      <div className="relative">
        {/* Celular: se desliza de lado. Escritorio: la primera foto grande y el resto en dos columnas. */}
        <ul
          key={images[0]?.path}
          aria-label="Imágenes del producto"
          className="no-scrollbar -mx-4 flex snap-x snap-mandatory gap-2 overflow-x-auto px-4 [scroll-padding-inline:1rem] sm:-mx-6 sm:px-6 lg:mx-0 lg:grid lg:grid-cols-2 lg:gap-4 lg:overflow-visible lg:px-0"
        >
          {images.map((img, i) => (
            <li key={img.path} className={`shrink-0 snap-center ${images.length > 1 ? "w-[88%]" : "w-full"} lg:w-auto ${i === 0 || (i === images.length - 1 && images.length % 2 === 0) ? "lg:col-span-2" : ""}`}>
              <button
                type="button"
                onClick={() => setZoomed(i)}
                aria-label={`Ampliar imagen ${i + 1} de ${images.length}`}
                className={`relative block w-full cursor-zoom-in focus-visible:-outline-offset-4 overflow-hidden rounded-[var(--radius)] bg-subtle aspect-[4/5] ${i === 0 || (i === images.length - 1 && images.length % 2 === 0) ? "lg:aspect-[1/1]" : ""}`}
              >
                <Image src={mediaUrl(img.path)} alt={img.alt} fill priority={i === 0} sizes={i === 0 ? "(min-width: 1024px) 58vw, 90vw" : "(min-width: 1024px) 29vw, 90vw"} className="object-cover" />
              </button>
            </li>
          ))}
          {images.length === 0 && <li className="flex aspect-[4/5] w-full items-center justify-center rounded-[var(--radius)] bg-subtle text-muted lg:col-span-2">Sin imagen</li>}
        </ul>
        {product.price?.discount_percent ? (
          <span className="pointer-events-none absolute left-4 top-4 rounded-full bg-sale px-3 py-1.5 text-sm font-semibold text-bg">−{product.price.discount_percent}%</span>
        ) : null}
        {zoomed !== null && images[zoomed] && <Lightbox images={images} index={zoomed} setIndex={setZoomed} />}
      </div>

      <div className="pb-20 lg:sticky lg:top-28 lg:self-start lg:pb-0">
        {product.brand && <p className="label">{product.brand.name}</p>}
        <h1 className="mt-1.5 font-display title-2">{product.name}</h1>
        <div className="mt-4">
          <Price price={variant?.price ?? null} size="lg" />
          <p className="mt-1 text-xs text-muted">{product.tax.label}</p>
          {variant?.price?.sale_ends_at && (
            <p className="mt-2 text-sm text-sale">
              Oferta válida hasta el{" "}
              {new Date(variant.price.sale_ends_at).toLocaleDateString("es-CL", {
                day: "numeric",
                month: "long",
                timeZone: "America/Santiago",
              })}
            </p>
          )}
        </div>

        {product.short_description && <p className="mt-5 text-lg leading-snug text-muted">{product.short_description}</p>}

        <div className="mt-8 space-y-6">
          {product.options.map((axis) => (
            <fieldset key={axis.code}>
              <legend className="text-[0.95rem]">
                {axis.name}:{" "}
                <span className="font-medium">{axis.values.find((v) => v.value === selected[axis.code])?.label}</span>
              </legend>
              <div className="mt-3 flex flex-wrap gap-2">
                {axis.values.map((v) => {
                  const active = selected[axis.code] === v.value;
                  const available = isAvailable(axis.code, v.value);
                  const soldOut = isSoldOut(axis.code, v.value);
                  const common = `transition-colors duration-[var(--motion-fast)] ${available ? "" : "opacity-40"}`;
                  const photo = axis.display === "swatch" ? product.variants.find((x) => x.options[axis.code] === v.value && x.image)?.image : null;
                  return photo && axis.values.length > 1 ? (
                    <button
                      key={v.value}
                      type="button"
                      onClick={() => choose(axis.code, v.value)}
                      aria-pressed={active}
                      aria-label={`${v.label}${soldOut ? " (agotado)" : available ? "" : " (otra combinación)"}`}
                      title={v.label}
                      className={`relative h-20 w-16 overflow-hidden rounded-[var(--radius-sm)] bg-subtle ring-offset-2 ring-offset-bg transition-shadow ${active ? "ring-2 ring-fg" : "hover:ring-1 hover:ring-fg/40"}`}
                    >
                      <Image src={mediaUrl(photo.path)} alt="" fill sizes="4rem" className={`object-cover ${available && !soldOut ? "" : "opacity-45"}`} />
                    </button>
                  ) : axis.display === "swatch" && v.color_hex ? (
                    <button
                      key={v.value}
                      type="button"
                      onClick={() => choose(axis.code, v.value)}
                      aria-pressed={active}
                      aria-label={`${v.label}${soldOut ? " (agotado)" : available ? "" : " (otra combinación)"}`}
                      title={v.label}
                      className={`relative flex h-10 w-10 items-center justify-center rounded-full border ${active ? "border-fg ring-2 ring-fg ring-offset-2 ring-offset-bg" : "border-border"} ${common}`}
                    >
                      {soldOut && <span aria-hidden className="sold-out-slash" />}
                      <span className="h-7 w-7 rounded-full border border-black/10" style={{ background: v.color_hex }} />
                    </button>
                  ) : (
                    <button
                      key={v.value}
                      type="button"
                      onClick={() => choose(axis.code, v.value)}
                      aria-pressed={active}
                      className={`h-12 min-w-14 rounded-[var(--radius-sm)] border px-4 text-[0.95rem] ${active ? "border-fg bg-fg text-bg" : "border-border hover:border-fg"} ${soldOut ? "line-through" : ""} ${common}`}
                    >
                      {v.label}
                      {soldOut && <span className="sr-only"> (agotado)</span>}
                    </button>
                  );
                })}
              </div>
            </fieldset>
          ))}
        </div>

        <div className="mt-10">
          <StockNote stock={variant?.stock} />
          <button type="button" disabled={!canBuy || adding} onClick={addToCart} className={buttonClass("primary", "h-14 w-full text-base")}>
            {buyLabel}
          </button>
        </div>

        {/* Barra fija en móvil con precio y acción */}
        <div className="fixed inset-x-0 bottom-0 z-30 flex items-center justify-between gap-4 border-t border-border bg-bg/95 px-4 py-3 backdrop-blur lg:hidden">
          <Price price={variant?.price ?? null} />
          <button type="button" disabled={!canBuy || adding} onClick={addToCart} className={buttonClass("primary", "h-11 px-5")}>
            {buyLabel}
          </button>
        </div>

        <div className="mt-10 divide-y divide-border border-y border-border">
          {product.description_html && (
            <details className="group/acc" open>
              <summary className="flex cursor-pointer list-none items-center justify-between py-5 font-semibold [&::-webkit-details-marker]:hidden">
                Descripción
                <span aria-hidden className="text-lg transition-transform group-open/acc:rotate-45">+</span>
              </summary>
              <div className="prose-flux pb-6 text-sm leading-relaxed text-muted" dangerouslySetInnerHTML={{ __html: product.description_html }} />
            </details>
          )}
          {product.specifications.length > 0 && (
            <details className="group/acc">
              <summary className="flex cursor-pointer list-none items-center justify-between py-5 font-semibold [&::-webkit-details-marker]:hidden">
                Características
                <span aria-hidden className="text-lg transition-transform group-open/acc:rotate-45">+</span>
              </summary>
              <dl className="divide-y divide-border pb-4 text-sm">
                {product.specifications.map((s) => (
                  <div key={s.name} className="flex justify-between gap-4 py-2.5">
                    <dt className="text-muted">{s.name}</dt>
                    <dd>{s.value}</dd>
                  </div>
                ))}
                {variant && (
                  <div className="flex justify-between gap-4 py-2.5">
                    <dt className="text-muted">SKU</dt>
                    <dd className="tabular-nums">{variant.sku}</dd>
                  </div>
                )}
              </dl>
            </details>
          )}
        </div>
      </div>
    </div>
  );
}

/**
 * Fotos que corresponden a la variante elegida. En el panel cada foto puede asociarse a una variante:
 * se muestran las de su mismo color (el eje con muestras) y las que no están asociadas a ninguna.
 */
function imagesFor(product: ProductDetail, variant: Variant | undefined) {
  const axis = product.options.find((o) => o.display === "swatch")?.code;
  if (!variant || !axis || !product.images.some((i) => i.variant_sku)) {
    // Sin asociación: todas, con la de la variante primero
    const own = variant?.image?.path;
    return [...product.images].sort((a, b) => Number(b.path === own) - Number(a.path === own));
  }
  const color = (sku: string) => product.variants.find((v) => v.sku === sku)?.options[axis];
  const mine = product.images.filter((i) => !i.variant_sku || color(i.variant_sku) === variant.options[axis]);
  return mine.length > 0 ? mine : product.images;
}

/** Foto ampliada a pantalla completa. Usa <dialog> nativo: atrapa el foco y se cierra con Escape. */
function Lightbox({ images, index, setIndex }: { images: ProductDetail["images"]; index: number; setIndex: (i: number | null) => void }) {
  const ref = useRef<HTMLDialogElement>(null);
  useEffect(() => {
    if (ref.current && !ref.current.open) ref.current.showModal();
  }, []);
  const move = (d: number) => setIndex((index + d + images.length) % images.length);
  const btn = "absolute z-10 flex h-12 w-12 items-center justify-center rounded-full bg-surface text-fg shadow-lg transition-colors hover:bg-fg hover:text-bg";
  const icon = (d: string) => (
    <svg aria-hidden width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.6"><path d={d} /></svg>
  );

  return (
    <dialog
      ref={ref}
      aria-label="Imagen ampliada"
      onClose={() => setIndex(null)}
      onKeyDown={(e) => {
        if (e.key === "ArrowRight") move(1);
        if (e.key === "ArrowLeft") move(-1);
      }}
      className="lightbox fixed inset-0 m-0 h-dvh max-h-none w-screen max-w-none bg-bg p-0 text-fg"
    >
      <button type="button" className="absolute inset-0 cursor-zoom-out" onClick={() => ref.current?.close()} aria-label="Cerrar imagen ampliada" tabIndex={-1}>
        <Image src={mediaUrl(images[index].path)} alt={images[index].alt} fill sizes="100vw" className="object-contain" />
      </button>
      <button type="button" onClick={() => ref.current?.close()} className={`${btn} right-4 top-4`} aria-label="Cerrar">
        {icon("M6 6l12 12M18 6L6 18")}
      </button>
      {images.length > 1 && (
        <>
          <button type="button" onClick={() => move(-1)} className={`${btn} bottom-4 left-4 lg:bottom-1/2`} aria-label="Imagen anterior">
            {icon("M15 6l-6 6 6 6")}
          </button>
          <button type="button" onClick={() => move(1)} className={`${btn} bottom-4 right-4 lg:bottom-1/2`} aria-label="Imagen siguiente">
            {icon("M9 6l6 6-6 6")}
          </button>
        </>
      )}
    </dialog>
  );
}

/** Aviso de disponibilidad de la variante elegida. */
function StockNote({ stock }: { stock?: StockStatus }) {
  if (!stock) return null;
  const text = {
    in_stock: "Disponible",
    low_stock: stock.quantity === 1 ? "¡Última unidad!" : `¡Quedan ${stock.quantity} unidades!`,
    out_of_stock: "Agotado por ahora",
    backorder: "Disponible por encargo",
  }[stock.availability];
  const tone = {
    in_stock: "bg-ok",
    low_stock: "bg-sale",
    out_of_stock: "bg-muted",
    backorder: "bg-accent",
  }[stock.availability];
  return (
    <p className="mb-4 flex items-center gap-2 text-sm font-medium" role="status">
      <span aria-hidden className={`h-2 w-2 rounded-full ${tone}`} />
      {text}
    </p>
  );
}
