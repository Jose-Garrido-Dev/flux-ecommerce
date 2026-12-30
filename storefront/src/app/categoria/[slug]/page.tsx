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
        <header data-hero-overlay className="relative isolate flex min-h-[24rem] items-end overflow-hidden bg-ink text-white lg:min-h-[min(62svh,38rem)]">
          <div className="settle absolute inset-0 -z-20">
            <Image src={mediaUrl(category.image.path)} alt="" fill priority sizes="100vw" className="object-cover" />
          </div>
          <div className="absolute inset-0 -z-10 bg-gradient-to-t from-black/75 via-black/20 to-black/55" />
          <Container className="pb-8 pt-28 sm:pb-12">{heading}</Container>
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
