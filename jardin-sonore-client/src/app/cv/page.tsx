import Link from "next/link";
import Image from "next/image";
import type {Metadata} from "next";
import {MapPinIcon, AcademicCapIcon, ArrowDownTrayIcon, BookOpenIcon, MusicalNoteIcon, SparklesIcon} from "@heroicons/react/24/outline";
import CvSection from "@/components/sections/CvSection";
import CvWorkshop from "@/components/sections/CvWorkshop";
import CtaSection from "@/components/sections/CtaSection";
import {cv, jardinSonore, type CvCourse, type CvExperience} from "@/i18n/dictionaries/cv";
import fr from "@/i18n/dictionaries/fr";
import "./print.css";

export const dynamic = "force-dynamic";

const title = `${cv.name} · ${cv.role}`;
const images = ["/images/cv-atelier.webp"];
export const metadata: Metadata = {
    title, description: cv.intro, robots: {index: false, follow: false},
    alternates: {canonical: "/cv"},
    openGraph: {title, description: cv.intro, url: "/cv", images},
    twitter: {card: "summary_large_image", title, description: cv.intro, images},
};

const cardEffect = "transition-[border-color,box-shadow] duration-200 hover:border-secondary/35 hover:shadow-sm focus-within:border-secondary/35 focus-within:shadow-sm motion-reduce:transition-none";
const icons = [SparklesIcon, BookOpenIcon, MusicalNoteIcon, AcademicCapIcon];
const tones = ["bg-primary-fixed text-primary-container", "bg-secondary-container text-secondary", "bg-tertiary-container text-white", "bg-primary-fixed text-primary-container"];
const colors: Record<string, string> = {
    eveil: "text-secondary",
    enseignement: "text-primary-container",
    direction: "text-tertiary",
    numerique: "text-secondary",
    artistique: "text-primary-container",
};

function Experiences({entries, cards = false, abbreviated = false}: {entries: CvExperience[]; cards?: boolean; abbreviated?: boolean}) {
    return <ul className={cards ? "cv-missions mt-5 grid gap-4 lg:grid-cols-3" : "cv-missions mt-5 space-y-7 print:space-y-0"}>
        {entries.map(({role, places, description, summary, note, photo, repertoire, projects}: CvExperience) =>
            <li key={role} className={cards ? `overflow-hidden rounded-2xl border border-outline-variant/60 bg-white px-5 pb-5 ${cardEffect}` : undefined}>
                {photo && <figure className="relative -mx-5 mb-4 aspect-[5/4] overflow-hidden">
                    <Image src={photo.src} alt={photo.alt} loading="eager" fetchPriority="low" fill sizes="(min-width: 1024px) 340px, 100vw"
                           className="object-cover object-[center_40%]" style={{objectPosition: photo.position}} />
                    {photo.credit && <figcaption className="absolute right-0 bottom-0 rounded-tl-lg bg-black/65 px-2 py-1 text-xs text-white">{photo.credit}</figcaption>}
                </figure>}
                <h3 className="font-serif text-xl font-semibold text-on-surface-variant">{role}</h3>
                {places.length > 0 && <ul className="mt-2 flex flex-wrap gap-1.5">
                    {places.map(({name, period, url}: CvExperience["places"][number]) =>
                        <li key={name} className="rounded-2xl bg-current/10 px-3 py-1 text-sm font-semibold">
                            {url ? <a href={url} target="_blank" rel="noreferrer" className="underline underline-offset-2">{name}</a> : name}
                            {period && <span className="font-normal whitespace-nowrap tabular-nums"> · {period}</span>}
                        </li>)}
                </ul>}
                <p className="mt-2 whitespace-pre-line leading-relaxed text-on-surface-variant">{abbreviated ? summary ?? description : description}{!abbreviated && note && <> <em>{note}</em></>}</p>
                {repertoire && <ul className="mt-2 divide-y divide-current/15">
                    {repertoire.map(({name, url, detail}) =>
                        <li key={name} className="py-1">
                            <strong>{url ? <a href={url} target="_blank" rel="noreferrer" className="underline underline-offset-2">{name}</a> : name}</strong>
                            <span className="block text-sm text-on-surface-variant print:text-[8pt]">{detail}</span>
                        </li>)}
                </ul>}
                {projects && <div className="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-sm print:text-[8pt]">
                    {projects.map(({name, url}: {name: string; url: string}) =>
                        <a key={url} href={url} target="_blank" rel="noreferrer" className="underline underline-offset-2">{name}</a>)}
                </div>}
            </li>)}
    </ul>;
}

function Courses({courses}: {courses: CvCourse[]}) {
    return <ul className="mt-3 divide-y divide-current/15">
        {courses.map(([date, name, school, url]) =>
            <li key={name} className="py-2.5 text-sm last:pb-0">
                <div className="text-on-surface-variant">
                    {url ? <a className="font-semibold underline underline-offset-4" href={url} target="_blank" rel="noreferrer">{name}</a> : <strong>{name}</strong>}
                    <span className="mt-1 block text-xs leading-relaxed">{school}{date && ` · ${date}`}</span>
                </div>
            </li>)}
    </ul>;
}

function Download() {
    return <a download href="/documents/emeric-riff-musique.pdf" className="inline-flex items-center gap-2 font-semibold underline underline-offset-4">
        <ArrowDownTrayIcon className="size-5" aria-hidden />{cv.download}
    </a>;
}

export default function CvPage() {
    const today = new Intl.DateTimeFormat("sv-SE", {timeZone: "Europe/Paris"}).format(new Date());
    const age = Number(today.slice(0, 4)) - Number(cv.birthDate.slice(0, 4)) - Number(today.slice(5) < cv.birthDate.slice(5));
    return <article id="cv" className="font-sans text-on-surface-variant">
        <div className="cv-sheet mx-auto max-w-[1104px] px-5 pt-20 pb-16 sm:px-8">
            <div className="cv-profile">
                <div className="flex items-center gap-4 md:gap-8">
                    <Image src="/images/cv-emeric.webp" alt={cv.photo} width={720} height={720} priority className="size-20 shrink-0 rounded-full object-cover md:order-2 md:size-48 md:rounded-[45%_45%_12%_12%]" />
                    <div className="flex-1">
                        <h1 className="font-serif text-4xl font-semibold text-secondary sm:text-6xl">{cv.name}</h1>
                        <p className="mt-2 font-serif text-lg font-semibold">{cv.role}</p>
                        <div className="mt-2 flex flex-wrap gap-4 text-sm font-semibold text-secondary print:gap-2">
                            <a className="hidden underline underline-offset-4 md:inline print:inline" href="https://fr.wikipedia.org/wiki/1989_en_musique"
                               target="_blank" rel="noreferrer" title={cv.birthMusic} aria-label={`${age} ${cv.years} · ${cv.birthMusic}`}>{age} {cv.years}</a>
                            <a className="inline-flex items-center gap-1 underline underline-offset-4" title={cv.map}
                               href={`https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(cv.location)}`} target="_blank" rel="noreferrer">
                                <MapPinIcon className="size-4" aria-hidden />{cv.location}
                            </a>
                            <a className="hidden underline print:inline" href={`mailto:${cv.email}`}>{cv.email}</a>
                        </div>
                    </div>
                </div>
                <p className="mt-4 max-w-3xl leading-relaxed">{cv.intro}</p>
                <p className="hidden print:block border-l-4 border-secondary pl-3 font-semibold text-secondary">{cv.fullResume} · <a className="underline" href={`${jardinSonore.url}cv`}>jardin-sonore.fr/cv</a><br /><i>{cv.name}</i></p>
                <div className="mt-4 flex flex-wrap items-center justify-center gap-4 text-primary-container md:justify-start print:hidden">
                    <a className="rounded-full bg-primary-container px-6 py-3 font-semibold text-white hover:bg-primary" href="#contact">{cv.contact}</a>
                    <Download />
                </div>
            </div>
            <ul className="mt-8 grid auto-rows-fr grid-cols-2 gap-x-3 gap-y-10 md:mt-16 md:grid-cols-4">
                {cv.degrees.map(([degree, field, school, year, documentUrl, schoolUrl], index) => {
                    const Icon = icons[index];
                    return <li key={field} className={`relative flex flex-col items-center rounded-2xl border border-outline-variant/60 bg-white px-2 pt-7 pb-3 md:pt-10 md:pb-5 text-center ${cardEffect}`}>
                        <span className={`absolute -top-6 left-1/2 grid size-12 -translate-x-1/2 place-items-center rounded-full ring-3 ring-background ${tones[index]}`}>
                            <Icon className="size-5" aria-hidden />
                        </span>
                        <strong className="font-serif text-lg font-semibold text-secondary lg:text-3xl">{degree}</strong>
                        <p className="mt-1 text-sm font-semibold">{field}</p>
                        <p className="mt-2 grow text-xs leading-relaxed"><a className="underline underline-offset-4" target="_blank" rel="noreferrer"
                            href={schoolUrl ?? fr.founder.training.linkHref}>{school}</a> · {year}</p>
                        <a className="mt-3 inline-block text-xs font-semibold text-primary-container underline underline-offset-4"
                           href={documentUrl} target="_blank" rel="noreferrer">
                            {cv.diploma}<span className="sr-only"> {field}</span>
                        </a>
                    </li>;
                })}
            </ul>
            <CvWorkshop />
            <div className="print:hidden">
                {[...cv.areas, cv.digital, cv.artistic].map(({id, title, entries}) =>
                    <CvSection key={id} id={id} title={title} color={colors[id]}>
                        <Experiences entries={entries} cards={id === cv.artistic.id} />
                    </CvSection>)}
                <CvSection id="formations" title={cv.allTrainingTitle} color="text-secondary" defaultExpanded={false}>
                    <div className="mt-6 gap-10 md:columns-2">
                        {cv.trainingGroups.map(group =>
                            <div key={group.title} className="mb-6 break-inside-avoid">
                                <h3 className="font-serif text-lg font-semibold">{group.title}</h3>
                                <Courses courses={group.courses} />
                            </div>)}
                    </div>
                </CvSection>
            </div>
            <div className="hidden print:block">
                {[cv.areas.slice(0, 2), [...cv.areas.slice(2), cv.digital, cv.artistic]].map((areas, index) =>
                    <div key={areas[0].id} className={index === 1 ? "cv-second-page" : undefined}>
                        {areas.map(area => <section key={area.id} className={`cv-print-section ${colors[area.id]}`} data-section={area.id}>
                            <h2>{area.title}</h2><Experiences abbreviated={area.id !== cv.artistic.id} entries={area.entries} cards={area.id === cv.artistic.id} />
                        </section>)}
                        {index === 1 && <>
                            <section className="cv-print-section cv-training"><h2>{cv.printTrainingTitle}</h2>
                                <Courses courses={cv.printCourses} />
                            </section>
                            <div className="cv-invitation text-center font-semibold">
                                <p>{cv.prompt}</p>
                                <p className="mt-1"><a href={`mailto:${cv.email}`}>{cv.email}</a>
                                </p>
                            </div>
                        </>}
                    </div>)}
            </div>
        </div>
        <div className="print:hidden">
            <CtaSection content={{
                eyebrow: fr.cta.eyebrow,
                title: cv.invitation,
                description: cv.prompt,
                quoteCta: cv.message,
                callCta: fr.cta.callCta,
            }}>
                <div className="mt-8 flex flex-wrap items-center justify-center gap-x-5 gap-y-2 text-sm"><Download /><Link href="/#intervenant-musical" className="underline">{cv.about}</Link><a href="https://www.linkedin.com/in/e-riff/" aria-label="LinkedIn" title="LinkedIn" className="font-bold text-lg">in</a></div>
            </CtaSection>
        </div>
    </article>;
}
