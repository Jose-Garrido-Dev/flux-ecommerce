import type { Metadata } from "next";
import Image from "next/image";
import Link from "next/link";
import { mediaUrl } from "@/lib/format";
import { notFound } from "next/navigation";
import { apiGetOrNull } from "@/lib/api";
import { listProducts, toApiQuery, type SearchParams } from "@/lib/catalog";
import type { CategoryDetail } from "@/lib/types";
import { Container } from "@/components/ui/Container";
import { Breadcrumbs } from "@/components/ui/Breadcrumbs";
import { CatalogView } from "@/components/catalog/CatalogView";

type Props = { params: Promise<{ slug: string }>; searchParams: Promise<SearchParams> };

const getCategory = (slug: string) =>
  apiGetOrNull<CategoryDetail>(`/catalog/categories/${encodeURIComponent(slug)}`, { tags: ["catalog"] });

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const category = await getCategory((await params).slug);
  return category
    ? { title: category.name, description: category.description ?? undefined, alternates: { canonical: `/categoria/${category.slug}` } }
    : {};
}

export default async function CategoryPage({ params, searchParams }: Props) {
  const { slug } = await params;
  const query = await searchParams;
  const category = await getCategory(slug);
  if (!category) notFound();

  const list = await listProducts(toApiQuery(query, { category: slug }));

  const crumbs = [
    { name: "Inicio", href: "/" },
    ...category.breadcrumbs.slice(0, -1).map((c) => ({ name: c.name, href: `/categoria/${c.slug}` })),
    { name: category.name },
  ];
  const heading = (
    <>
      <h1 className="font-display title-1">{category.name}</h1>
      {category.description && <p className="mt-3 max-w-xl text-lg leading-snug">{category.description}</p>}
      {category.children.length > 0 && (
        <ul className="mt-6 flex flex-wrap gap-2">
          {category.children.map((c) => (
            <li key={c.slug}>
              <Link href={`/categoria/${c.slug}`} className="inline-block rounded-full border border-current px-5 py-2.5 text-sm font-medium transition-opacity hover:opacity-70">
                {c.name}
              </Link>
            </li>
          ))}
        </ul>
      )}
    </>
  );

  return (
    <>
      {category.image ? (
        <header className="grid overflow-hidden text-ink md:grid-cols-2" style={{ background: `var(--color-pop-${tone(category.slug)})` }}>
          <Container className="flex flex-col justify-center py-10 sm:py-14 md:max-w-none md:pr-6 2xl:pl-[max(2.5rem,calc((100vw-92rem)/2+2.5rem))]">
            <div className="fade-up">{heading}</div>
          </Container>
          <div className="relative min-h-60 overflow-hidden md:min-h-[min(46svh,26rem)]">
            <Image src={mediaUrl(category.image.path)} alt="" fill priority sizes="(min-width: 768px) 50vw, 100vw" className="settle object-cover" />
          </div>
        </header>
      ) : (
        <Container className="pt-10">{heading}</Container>
      )}
      <Container className="py-6 sm:py-8">
        <Breadcrumbs items={crumbs} />
        <div className="mt-6 sm:mt-8">
          <CatalogView list={list} pathname={`/categoria/${slug}`} params={query} />
        </div>
      </Container>
    </>
  );
}

/** Color vivo del tema para la categoría: siempre el mismo para el mismo nombre. */
function tone(slug: string): number {
  return ([...slug].reduce((n, c) => n + c.charCodeAt(0), 0) % 4) + 1;
}
