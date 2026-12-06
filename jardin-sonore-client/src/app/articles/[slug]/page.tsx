import type {Metadata} from "next";
import {readArticle} from "@/lib/articles";
import {getSiteUrl} from "@/lib/site-url";
import ArticleReading from "@/components/ArticleReading";
import Breadcrumbs from "@/components/Breadcrumbs";

type Props = {params: Promise<{slug: string}>};
export async function generateMetadata({params}: Props): Promise<Metadata> {
    const article = await readArticle((await params).slug);
    const title = article.seoTitle || article.title;
    const description = article.seoDescription || article.summary;
    const url = `/articles/${article.slug}`;
    return {title, description, alternates: {canonical: url}, openGraph: {type: "article", title, description, url,
        publishedTime: article.publishedAt, modifiedTime: article.updatedAt, images: article.coverImage ? [article.coverImage] : undefined}};
}
export default async function ArticlePage({params}: Props) {
    const article = await readArticle((await params).slug);
    const authorUrl = getSiteUrl() + "/#intervenant-musical";
    const schema = {"@context":"https://schema.org","@type":"Article",headline:article.title, datePublished:article.publishedAt,
        dateModified:article.updatedAt, author:{"@type":"Person",name:article.author,url:authorUrl},image:article.coverImage || undefined};
    return <>
        <script type="application/ld+json" dangerouslySetInnerHTML={{__html: JSON.stringify(schema).replace(/</g,"\\u003c")}}/>
        <div className="mx-auto max-w-[44rem] px-5 pt-28">
            <Breadcrumbs pathname={"/articles/" + article.slug} currentLabel={article.title} />
        </div>
        <ArticleReading article={article} hasBreadcrumb />
    </>;
}
