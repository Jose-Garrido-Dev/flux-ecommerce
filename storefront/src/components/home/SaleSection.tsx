import type { ProductCard } from "@/lib/types";
import { Container } from "@/components/ui/Container";
import { ProductGrid } from "@/components/catalog/ProductCard";
import { SectionHeading } from "./SectionHeading";

/** Ofertas vigentes, con la fecha real de término más próxima. */
export function SaleSection({ products }: { products: ProductCard[] }) {
  const ends = products
    .map((p) => p.price?.sale_ends_at)
    .filter((d): d is string => !!d)
    .sort()[0];

  return (
    <Container>
      <SectionHeading title="En oferta" href="/catalogo?on_sale=1" linkLabel="Ver ofertas">
        {ends && (
          <p className="mt-2 text-sale">
            La primera termina el {new Date(ends).toLocaleDateString("es-CL", { day: "numeric", month: "long", timeZone: "America/Santiago" })}
          </p>
        )}
      </SectionHeading>
      <ProductGrid products={products.slice(0, 4)} />
    </Container>
  );
}
