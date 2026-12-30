"use client";

import {useState, type ReactNode} from "react";
import {ChevronDownIcon} from "@heroicons/react/24/outline";

interface CvSectionProps {
    id: string;
    title: string;
    color: string;
    children: ReactNode;
    defaultExpanded?: boolean;
}

export default function CvSection({id, title, color, children, defaultExpanded = true}: CvSectionProps) {
    const [expanded, setExpanded] = useState(defaultExpanded);

    return <section id={id} className={`mt-12 scroll-mt-24 ${color}`}>
        <h2 className="font-serif text-2xl font-semibold sm:text-3xl">
            <button type="button" className="flex w-full items-center justify-between gap-4 border-b border-current/25 pb-3 text-left print:border-0 print:pb-0"
                    aria-expanded={expanded} aria-controls={`${id}-content`} onClick={() => setExpanded(!expanded)}>
                {title}
                <ChevronDownIcon aria-hidden className={`size-6 shrink-0 ${expanded ? "rotate-180" : ""}`} />
            </button>
        </h2>
        <div id={`${id}-content`} className={expanded ? "" : "hidden"}>{children}</div>
    </section>;
}
