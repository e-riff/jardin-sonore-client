"use client";

import {useEffect, useState} from "react";
import ArticleReading from "@/components/ArticleReading";
import type {Article} from "@/lib/articles";
import fr from "@/i18n/dictionaries/fr";

export default function ArticlePreview({editorOrigin}: {editorOrigin: string}) {
    const [article, setArticle] = useState<Article | null>(null);
    useEffect(() => {
        // Only accept the reply on the private channel created by this tab.
        if (!window.opener) return;
        const channel = new MessageChannel();
        channel.port1.onmessage = (event: MessageEvent<Article>) => setArticle(event.data);
        window.opener.postMessage("article-preview-ready", editorOrigin, [channel.port2]);
        return () => channel.port1.close();
    }, [editorOrigin]);
    return article ? <ArticleReading article={article}/> : <p className="mx-auto max-w-3xl px-6 pt-32">{fr.articles.previewPending}</p>;
}
