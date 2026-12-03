import {notFound} from "next/navigation";

export type ArticleSummary = {slug: string; title: string; summary: string; coverImage: string | null; coverAlt: string | null; publishedAt: string; updatedAt: string};
export type Article = ArticleSummary & {
    author: string; seoTitle: string | null; seoDescription: string | null;
    blocks: {kind: string; html?: string; text?: string | null; items?: string[]; itemsHtml?: (string | null)[]; attribution?: string; image?: string; alt?: string}[];
    sources: {label: string; url?: string | null}[];
};

async function read<T>(suffix: string): Promise<T> {
    const base = process.env.PORTAL_API_BASE_URL;
    if (!base) throw new Error("Missing article API origin");
    const response = await fetch(new URL(`/api/articles${suffix}`, base), {cache: "no-store", signal: AbortSignal.timeout(10000)});
    if (response.status === 404) notFound();
    if (!response.ok) throw new Error("Article service unavailable");
    return response.json();
}

export const readArticles = (page: number) => read<{items: ArticleSummary[]; pages: number}>(`?page=${page}`);
export const readArticle = (slug: string) => read<Article>(`/${encodeURIComponent(slug)}`);
