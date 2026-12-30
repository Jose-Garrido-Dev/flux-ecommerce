import type { ProductCard, Slide } from "./types";
import { formatMoney } from "./format";

/** Diapositivas armadas solas con productos del catálogo, para tiendas que aún no diseñan su portada. */
export function productSlides(products: ProductCard[], lead: { title: string; subtitle?: string | null; cta?: { label: string; href: string } | null }): Slide[] {
  const withPhoto = products.filter((p, i) => p.image && products.findIndex((q) => q.id === p.id) === i).slice(0, 4);
  return withPhoto.map((p, i) => ({
    title: i === 0 ? lead.title : p.name,
    subtitle: i === 0 ? (lead.subtitle ?? null) : p.price ? `Desde ${formatMoney(p.price.amount)}, IVA incluido` : null,
    image: p.image!,
    image_style: "photo",
    color: null,
    button_label: i === 0 ? (lead.cta?.label ?? null) : "Ver producto",
    button_link: i === 0 ? (lead.cta?.href ?? null) : `/producto/${p.slug}`,
  }));
}
