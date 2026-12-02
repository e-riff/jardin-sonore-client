import Image from "next/image";
import Link from "next/link";
import {notFound} from "next/navigation";
import {readArticles} from "@/lib/articles";
import fr from "@/i18n/dictionaries/fr";

type Props = {searchParams: Promise<{page?: string}>};
const url = (page: number) => page === 1 ? "/articles" : `/articles?page=${page}`;
export async function generateMetadata({searchParams}: Props) {
    const page = Number((await searchParams).page ?? 1);
    return {title: fr.articles.title, alternates: {canonical: url(page)}};
}
export default async function ArticlesPage({searchParams}: Props) {
    const page = Number((await searchParams).page ?? 1);
    if (!Number.isSafeInteger(page) || page < 1) notFound();
    const {items, pages} = await readArticles(page);
    return <section className="mx-auto max-w-3xl px-6 pb-20 pt-32">
        <h1 className="font-serif text-5xl text-primary after:mt-5 after:block after:h-px after:w-16 after:bg-primary/60">{fr.articles.title}</h1>
        {items.length === 0 && <p className="mt-8">{fr.articles.empty}</p>}
        {items.map(item => <article key={item.slug} className="border-b border-primary/15"><Link className="group block rounded-lg px-3 py-9 transition hover:bg-primary/5 focus-visible:outline-2 focus-visible:outline-primary" href={`/articles/${item.slug}`} aria-label={item.title}>
            <div className={`grid items-center gap-x-4 gap-y-3 ${item.coverImage ? "grid-cols-[5rem_minmax(0,1fr)] sm:grid-cols-[7rem_minmax(0,1fr)]" : "grid-cols-1"}`}>
                {item.coverImage && <div className="relative col-start-1 row-start-1 aspect-[4/3] self-center overflow-hidden rounded-lg bg-primary/5 sm:row-span-2">
                    <Image src={item.coverImage} alt="" fill sizes="(min-width: 640px) 112px, 80px" unoptimized className="object-cover"/>
                </div>}
                <div className={item.coverImage ? "col-start-2 row-start-1 min-w-0" : "min-w-0"}>
                    <time className="font-sans text-xs tracking-wide text-on-surface-variant" dateTime={item.publishedAt}>{new Date(item.publishedAt).toLocaleDateString("fr-FR")}</time>
                    <h2 className="mb-0 mt-2 font-serif text-2xl text-secondary transition group-hover:text-primary">{item.title}</h2>
                </div>
                <p className={`max-w-prose text-base leading-relaxed text-on-surface-variant ${item.coverImage ? "col-span-2 row-start-2 sm:col-span-1 sm:col-start-2" : ""}`}>{item.summary}</p>
            </div>
        </Link></article>)}
        {pages > 1 && <nav className="mt-6 flex justify-between">{page > 1 && <Link href={url(page-1)}>{fr.articles.previous}</Link>}
            {page < pages && <Link href={url(page+1)}>{fr.articles.next}</Link>}</nav>}
    </section>;
}
