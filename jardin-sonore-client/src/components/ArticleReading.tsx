import type {Article} from "@/lib/articles";
import fr from "@/i18n/dictionaries/fr";

function inline(text?: string | null) {
    return (text ?? "").split(/(\*\*[^*]+\*\*|\*[^*]+\*|\[[^\]]+\]\(https?:\/\/[^\s)]+\))/g).map((part, i) => {
        if (part.startsWith("**") && part.endsWith("**")) return <strong key={i}>{part.slice(2,-2)}</strong>;
        if (part.startsWith("*") && part.endsWith("*")) return <em key={i}>{part.slice(1,-1)}</em>;
        const match = /^\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)$/.exec(part);
        return match ? <a className="text-primary underline" key={i} href={match[2]}>{match[1]}</a> : part;
    });
}
export default function ArticleReading({article, hasBreadcrumb = false}: {article: Article; hasBreadcrumb?: boolean}) {
    const authorUrl = "/#intervenant-musical";
    return <article className={["mx-auto max-w-[44rem] px-5 pb-16", hasBreadcrumb ? "pt-6" : "pt-28"].join(" ")}>
        <h1 className="font-serif text-4xl leading-tight text-primary sm:text-5xl">{article.title}</h1>
        <p className="my-4 font-sans text-sm text-on-surface-variant"><a href={authorUrl}>{article.author}</a> · <time dateTime={article.publishedAt}>{new Date(article.publishedAt).toLocaleDateString("fr-FR")}</time></p>
        <p className="my-8 border-l-2 border-primary/40 pl-5 text-lg leading-relaxed text-on-surface-variant">{article.summary}</p>
        {article.coverImage && <img src={article.coverImage} alt={article.coverAlt ?? ""} className="mx-auto my-6 max-h-[360px] w-auto max-w-full rounded-xl object-contain"/>}
        <div className="space-y-5 text-base leading-7 text-on-surface-variant">{article.blocks.map((block,i) => {
            const content = block.html ? <span dangerouslySetInnerHTML={{__html: block.html}}/> : inline(block.text);
            if (block.kind === "heading") return <h2 key={i} className="pt-6 font-serif text-2xl text-secondary after:mt-3 after:block after:h-px after:w-12 after:bg-primary/60">{block.text}</h2>;
            if (block.kind === "quote") return <blockquote key={i} className="relative isolate overflow-hidden rounded-xl border-l-2 border-primary/60 bg-primary/5 px-6 py-7 font-serif text-xl leading-relaxed sm:px-9 sm:text-xl"><span aria-hidden="true" className="pointer-events-none absolute -left-1 -top-8 -z-10 select-none font-serif text-[10rem] leading-none text-primary/10">“</span>{content}{block.attribution && <footer className="mt-4 text-base text-on-surface-variant">{block.attribution}</footer>}</blockquote>;
            if (block.kind === "list") return <ul key={i} className={article.blocks[i-1]?.kind === "text" ? "!mt-2 list-disc space-y-1 pl-6" : "list-disc space-y-1 pl-6"}>{block.items?.map((item,j) => <li key={j}>{typeof block.itemsHtml?.[j] === "string" ? <span dangerouslySetInnerHTML={{__html: block.itemsHtml[j]}}/> : inline(item)}</li>)}</ul>;
            return <div key={i} className={block.kind === "split" ? "grid items-center gap-5 sm:grid-cols-2" : ""}>
                {block.image && <img src={block.image} alt={block.alt ?? ""} loading="lazy" className="mx-auto my-6 max-h-[360px] w-auto max-w-full rounded-xl object-contain"/>}
                {block.text && <p className="whitespace-pre-line">{content}</p>}</div>;
        })}</div>
        {article.sources.length > 0 && <details className="group mt-12 overflow-hidden rounded-xl border border-primary/15 bg-primary/5">
            <summary className="flex cursor-pointer list-none items-center justify-between gap-4 px-5 py-5 font-sans font-semibold text-primary [&::-webkit-details-marker]:hidden">
                {fr.articles.sources}<span aria-hidden="true" className="transition-transform group-open:rotate-180">⌄</span>
            </summary>
            <ul className="divide-y divide-primary/10 px-5 pb-2">{article.sources.map((source,i) => <li key={i}>
                {source.url ? <a className="block rounded-md py-4 text-base leading-relaxed text-on-surface-variant break-words transition hover:text-primary hover:underline focus-visible:underline focus-visible:outline-2 focus-visible:outline-primary" href={source.url}>{source.label}</a>
                    : <p className="py-4 text-base leading-relaxed text-on-surface-variant break-words">{source.label}</p>}
            </li>)}</ul>
        </details>}
    </article>;
}
