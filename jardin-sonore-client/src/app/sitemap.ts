import type {MetadataRoute} from "next";
import {getSiteUrl} from "@/lib/site-url";
import {showLegalPage} from "@/lib/legal-publication";

import {readArticles} from "@/lib/articles";

export const dynamic = "force-dynamic";
const siteUrl = getSiteUrl();

export default async function sitemap(): Promise<MetadataRoute.Sitemap> {
    const articles: MetadataRoute.Sitemap = [];
    let page = 1;
    let pages: number;
    do {
        const result = await readArticles(page++);
        pages = result.pages;
        for (const article of result.items) {
            articles.push({url: `${siteUrl}/articles/${article.slug}`, lastModified: article.updatedAt});
        }
    } while (page <= pages);
    return [
        {url: `${siteUrl}/articles`},
        ...articles,
        {
            url: siteUrl,
            changeFrequency: "monthly",
            priority: 1,
        },
        {
            url: `${siteUrl}/eveil-musical-creche`,
            changeFrequency: "monthly",
            priority: 0.8,
        },
        ...(showLegalPage ? [{
            url: `${siteUrl}/mentions-legales`,
            changeFrequency: "yearly",
            priority: 0.2,
        } as const] : []),
    ];
}
