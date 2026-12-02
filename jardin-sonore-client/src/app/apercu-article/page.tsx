import ArticleReading from "@/components/ArticleReading";
import type {Article} from "@/lib/articles";
import fr from "@/i18n/dictionaries/fr";

export const dynamic = "force-dynamic";
export const metadata = {robots: {index: false, follow: false}, referrer: "no-referrer" as const};

export default async function PreviewPage({searchParams}: {searchParams: Promise<{key?: string}>}) {
    const {key} = await searchParams;
    if (key && /^[a-f0-9]{64}$/.test(key) && process.env.PORTAL_API_BASE_URL) {
        const response = await fetch(new URL(`/api/articles/preview/${key}`, process.env.PORTAL_API_BASE_URL), {cache: "no-store"});
        if (response.ok) return <div data-article-preview><ArticleReading article={await response.json() as Article}/></div>;
    }
    return <p className="mx-auto max-w-3xl px-6 pt-32">{fr.articles.previewPending}</p>;
}
