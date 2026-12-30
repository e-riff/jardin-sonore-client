"use client";

import {useEffect, useRef, useState} from "react";
import {getImageProps} from "next/image";
import {XMarkIcon} from "@heroicons/react/24/outline";
import {cv, jardinSonore} from "@/i18n/dictionaries/cv";
import styles from "./CvWorkshop.module.css";

const desktop = getImageProps({src: "/images/cv-atelier.webp", width: 1672, height: 941, sizes: "(max-width: 1104px) 100vw, 1104px", alt: ""});
const mobile = getImageProps({src: "/images/cv-portrait.webp", width: 1122, height: 1402, sizes: "100vw", alt: ""});

export default function CvWorkshop() {
    const [selected, setSelected] = useState<number | null>(null);
    const [preview, setPreview] = useState<number | null>(null);
    const active = selected ?? preview;
    const area = active === null ? null : cv.areas[active];
    const detailRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (selected !== null && window.matchMedia("(width < 48rem)").matches) {
            detailRef.current?.scrollIntoView({block: "nearest"});
        }
    }, [selected]);

    function close() { setPreview(null); setSelected(null); }

    const summary = area?.summary.split(jardinSonore.name);
    const detail = area && <div key={area.id} className={styles.detail} data-area={area.id}>
        <button className="absolute right-1 top-1 p-3" aria-label={cv.close} onClick={close}><XMarkIcon className="size-5" /></button>
        <h2 id="cv-detail-title" className="pr-6 font-serif text-xl font-semibold lg:text-2xl">{area.title}</h2>
        <p className="my-4 leading-relaxed text-on-surface-variant md:max-lg:my-3 md:max-lg:text-[0.9375rem] md:max-lg:leading-snug">{summary?.[0]}{summary?.[1] && <><a href={jardinSonore.url} className="underline underline-offset-2">{jardinSonore.name}</a>{summary[1]}</>}</p>
        <a className={styles.experiences} href={`#${area.id}`} onClick={() => {
            close();
            document.getElementById(area.id)?.querySelector<HTMLButtonElement>("button[aria-expanded=false]")?.click();
        }}>{cv.more}</a>
    </div>;

    return <section className="my-12 print:hidden" aria-label={cv.explore}
                    onKeyDown={event => { if (event.key === "Escape") close(); }}>
        <p className="mb-3 text-center text-sm text-on-surface-variant">{cv.explore}</p>
        <div className="relative" onPointerLeave={() => setPreview(null)}>
            <div className="relative">
                <picture>
                    <source media="(max-width: 767px)" srcSet={mobile.props.srcSet} sizes={mobile.props.sizes} />
                    <img {...desktop.props} alt="" className="block aspect-[1122/1402] h-auto w-full rounded-2xl md:aspect-[1672/941]" />
                </picture>
                {cv.areas.map(({id, label}, index) =>
                    <button key={id} type="button" className={styles.target} data-area={id}
                            onPointerEnter={event => {
                                if (event.pointerType === "mouse" && window.matchMedia("(min-width: 48rem)").matches) {
                                    setPreview(index);
                                }
                            }}
                            aria-expanded={active === index} aria-controls="cv-detail"
                            onClick={() => {
                                setPreview(null);
                                setSelected(selected === index ? null : index);
                            }}>
                        <svg aria-hidden="true" viewBox="0 0 100 100" preserveAspectRatio="none">
                            <line x1="0" y1="0" x2="100" y2="100" vectorEffect="non-scaling-stroke" />
                        </svg>
                        <span>{label}<b aria-hidden="true">{selected === index ? "−" : "+"}</b></span>
                    </button>)}
            </div>
            <div ref={detailRef} id="cv-detail" aria-live="polite" className="mt-4 scroll-mb-4 md:absolute md:inset-y-0 md:right-[3%] md:mt-0 md:flex md:w-[37%] md:items-center">
                {detail}
            </div>
        </div>
    </section>;
}
