"use client";

import {useEffect, useRef, useState} from "react";
import {getImageProps} from "next/image";
import {XMarkIcon} from "@heroicons/react/24/outline";
import {cv} from "@/i18n/dictionaries/cv";
import styles from "./CvWorkshop.module.css";

const desktop = getImageProps({unoptimized: true, src: "/images/cv-atelier.webp", width: 1672, height: 941, alt: ""});
const mobile = getImageProps({unoptimized: true, src: "/images/cv-portrait.webp", width: 1122, height: 1402, alt: ""});

export default function CvWorkshop() {
    const [preview, setPreview] = useState<number | null>(null);
    const [selected, setSelected] = useState<number | null>(null);
    const photo = useRef<HTMLDivElement>(null);
    const dialog = useRef<HTMLDialogElement>(null);
    const [modalOpen, setModalOpen] = useState(false);
    const active = selected ?? preview;
    const area = active === null ? null : cv.areas[active];

    useEffect(() => {
        if (modalOpen) dialog.current?.showModal();
        const desktopLayout = window.matchMedia("(min-width: 768px)");
        desktopLayout.addEventListener("change", close);
        return () => desktopLayout.removeEventListener("change", close);
    }, [modalOpen]);

    function close() {
        dialog.current?.close();
        setModalOpen(false);
        setPreview(null);
        setSelected(null);
    }

    const detail = area && <div key={area.id} className={styles.detail} data-area={area.id}>
        <button className="absolute right-1 top-1 p-3" aria-label={cv.close} onClick={close}><XMarkIcon className="size-5" /></button>
        <h2 id="cv-detail-title" className="pr-6 font-serif text-xl font-semibold lg:text-2xl">{area.title}</h2>
        <p className="my-4 leading-relaxed text-on-surface-variant md:max-lg:my-3 md:max-lg:text-[0.9375rem] md:max-lg:leading-snug">{area.summary}</p>
        <a className={styles.experiences} href={`#${area.id}`} onClick={() => {
            if (modalOpen) close();
            document.getElementById(area.id)?.querySelector<HTMLButtonElement>("button[aria-expanded=false]")?.click();
        }}>{cv.more}</a>
    </div>;

    return <section className="my-12 print:hidden" aria-label={cv.explore}
                    onKeyDown={event => { if (event.key === "Escape") close(); }}>
        <p className="mb-3 text-center text-sm text-on-surface-variant">{cv.explore}</p>
        <div className="relative" onPointerLeave={() => setPreview(null)}>
            <div ref={photo} className="relative">
                <picture>
                    <source media="(max-width: 767px)" srcSet={mobile.props.src} />
                    <img {...desktop.props} alt="" className="block aspect-[1122/1402] h-auto w-full rounded-2xl md:aspect-[1672/941]" />
                </picture>
                {cv.areas.map(({id, title}, index) =>
                    <button key={id} type="button" className={styles.target} data-area={id}
                            aria-expanded={active === index} aria-controls={modalOpen ? "cv-dialog" : "cv-detail"}
                            onPointerEnter={event => { if (event.pointerType === "mouse" && window.matchMedia("(min-width: 768px)").matches) setPreview(index); }}
                            onClick={() => {
                                setPreview(null);
                                if (photo.current && !window.matchMedia("(min-width: 768px)").matches) {
                                    const bounds = photo.current.getBoundingClientRect();
                                    dialog.current?.style.setProperty("--image-center", `${bounds.top + bounds.height / 2}px`);
                                    setModalOpen(true);
                                    setSelected(index);
                                    return;
                                }
                                setSelected(selected === index ? null : index);
                            }}>
                        <span>{title}</span>
                    </button>)}
            </div>
            <div id="cv-detail" aria-live="polite" className="md:absolute md:inset-y-0 md:right-[3%] md:flex md:w-[37%] md:items-center">
                {!modalOpen && detail}
            </div>
            <dialog id="cv-dialog" ref={dialog} className={styles.dialog} aria-labelledby="cv-detail-title" onCancel={close}
                    onClick={event => { if (event.target === event.currentTarget) close(); }}>
                {modalOpen && detail}
            </dialog>
        </div>
    </section>;
}
