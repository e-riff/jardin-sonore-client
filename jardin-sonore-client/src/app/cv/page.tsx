import Link from "next/link";
import Image from "next/image";
import type {Metadata} from "next";
import {BriefcaseIcon, MapPinIcon, AcademicCapIcon, ArrowDownTrayIcon, BookOpenIcon, MusicalNoteIcon, SparklesIcon} from "@heroicons/react/24/outline";
import CvSection from "@/components/sections/CvSection";
import CvWorkshop from "@/components/sections/CvWorkshop";
import CtaSection from "@/components/sections/CtaSection";
import {cv, type CvCourse, type CvExperience} from "@/i18n/dictionaries/cv";
import fr from "@/i18n/dictionaries/fr";
import "./print.css";

export const dynamic = "force-dynamic";

const title = `${cv.name} · ${cv.roles.join(" · ")}`;
const images = ["/images/cv-atelier.webp"];
export const metadata: Metadata = {
    title, description: cv.intro, robots: {index: false, follow: false},
    alternates: {canonical: "/cv"},
    openGraph: {title, description: cv.intro, url: "/cv", images},
    twitter: {card: "summary_large_image", title, description: cv.intro, images},
};

const icons = [SparklesIcon, BookOpenIcon, MusicalNoteIcon, AcademicCapIcon];
const tones = ["bg-primary-fixed text-primary-container", "bg-secondary-container text-secondary", "bg-tertiary-container text-white", "bg-primary-fixed text-primary-container"];
const colors: Record<string, string> = {
    eveil: "text-secondary",
    enseignement: "text-primary-container",
    direction: "text-tertiary",
    numerique: "text-secondary",
};

function degreeCourses(degrees: typeof cv.degrees): CvCourse[] {
    return degrees.map(([degree, field, school, year, documentUrl]) =>
        [year, `${degree} · ${field}`, school, documentUrl]);
}

function Experiences({entries}: {entries: CvExperience[]}) {
    return <ol className="cv-timeline mt-5 ml-1.5 border-l border-current/25">
        {entries.map(({period, role, place, description, url, descriptionLink}) =>
            <li key={role} className="relative pb-7 pl-6 last:pb-0 before:absolute before:top-1.5 before:-left-1.5 before:size-3 before:rounded-full before:bg-current before:ring-4 before:ring-background">
                {period && <b className="block text-sm">{period}</b>}
                <h4 className="font-serif text-lg font-semibold text-on-surface-variant">{role}</h4>
                {place && <div className="mt-1 text-sm font-semibold">
                    {url ? <a href={url} target="_blank" rel="noreferrer" className="underline underline-offset-4">{place}</a> : place}
                </div>}
                <p className="mt-2 leading-relaxed text-on-surface-variant">{descriptionLink && description.includes(descriptionLink.text) ? (() => {
                    const [before, after] = description.split(descriptionLink.text);
                    return <>{before}<a href={descriptionLink.url} target="_blank" rel="noreferrer" className="underline underline-offset-4">{descriptionLink.text}</a>{after}</>;
                })() : description}</p>
            </li>)}
    </ol>;
}

function Courses({courses}: {courses: CvCourse[]}) {
    return <ul className="mt-3 divide-y divide-current/15">
        {courses.map(([date, name, school, url]) =>
            <li key={name} className="py-2.5 text-sm last:pb-0">
                <div className="text-on-surface-variant">
                    {url ? <a className="font-semibold underline underline-offset-4" href={url} target="_blank" rel="noreferrer">{name}</a> : <strong>{name}</strong>}
                    <span className="mt-1 block text-xs leading-relaxed">{school} · {date}</span>
                </div>
            </li>)}
    </ul>;
}

function PrintFooter({page}: {page: number}) {
    return <div className="cv-footer hidden">
        <strong>{cv.name}</strong>
        <a href="https://jardin-sonore.fr/#contact">jardin-sonore.fr/#contact</a>
        <span>{page} / 2</span>
    </div>;
}

function Download() {
    return <a download href="/documents/emeric-riff-musique.pdf" className="inline-flex items-center gap-2 font-semibold underline underline-offset-4">
        <ArrowDownTrayIcon className="size-5" aria-hidden />{cv.download}
    </a>;
}

export default function CvPage() {
    const today = new Intl.DateTimeFormat("sv-SE", {timeZone: "Europe/Paris"}).format(new Date());
    const age = Number(today.slice(0, 4)) - Number(cv.birthDate.slice(0, 4)) - Number(today.slice(5) < cv.birthDate.slice(5));
    const birthday = new Intl.DateTimeFormat("fr-FR", {dateStyle: "long", timeZone: "UTC"}).format(new Date(cv.birthDate));
    return <article id="cv" className="font-sans text-on-surface-variant">
        <div className="cv-sheet mx-auto max-w-[1104px] px-5 pt-32 pb-16 sm:px-8">
            <div className="cv-profile grid items-center gap-8 md:grid-cols-[1fr_27%]">
                <div>
                    <h1 className="font-serif text-5xl font-semibold text-secondary sm:text-6xl">{cv.name}</h1>
                    <p className="mt-4 grid gap-x-4 gap-y-1 font-serif text-xl font-semibold sm:grid-cols-[max-content_1fr] md:grid-cols-1 lg:grid-cols-[max-content_1fr]">
                        {cv.roles.map(role => <span key={role} className="border-l-2 border-primary/50 pl-2">{role}</span>)}
                    </p>
                    <div className="mt-4 flex flex-wrap items-center gap-x-5 gap-y-2 text-sm font-semibold text-secondary">
                        <a className="underline underline-offset-4 print:hidden" aria-label={`${age} ${cv.years} · ${cv.birthMusic}`} title={cv.birthMusic} target="_blank" rel="noreferrer" href="https://fr.wikipedia.org/wiki/1989_en_musique">{age} {cv.years}</a>
                        <span className="hidden print:inline">{cv.born} {birthday}</span>
                        <a className="inline-flex items-center gap-1 underline underline-offset-4" href={`https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(cv.location)}`} target="_blank" rel="noreferrer" title={cv.map}>
                            <MapPinIcon className="size-5" aria-hidden />{cv.location}
                        </a>
                        <Link href="/#intervenant-musical" className="underline underline-offset-4 print:hidden">{cv.about}</Link>
                        <a href="https://www.linkedin.com/in/e-riff/" target="_blank" rel="noreferrer" className="underline underline-offset-4">LinkedIn</a>
                    </div>
                    <p className="mt-5 max-w-3xl text-lg leading-relaxed">{cv.intro}</p>
                    <p className="mt-3 max-w-3xl text-lg leading-relaxed">{cv.earlyYears}</p>
                    <a className="cv-contact hidden print:inline-block" href="https://jardin-sonore.fr/#contact">{cv.contact}</a>
                    <div className="mt-6 flex flex-wrap items-center gap-5 text-primary-container print:hidden">
                        <a className="rounded-full bg-primary-container px-6 py-3 font-semibold text-white hover:bg-primary" href="#contact">{cv.contact}</a>
                        <Download />
                    </div>
                </div>
                <Image src="/images/cv-emeric.webp" alt={cv.photo} width={720} height={720} priority
                       className="row-start-1 size-32 rounded-full object-cover md:col-start-2 md:size-full md:aspect-square md:h-auto md:rounded-[45%_45%_12%_12%]" />
            </div>
            <ul className="mt-16 grid grid-cols-2 gap-x-3 gap-y-10 md:grid-cols-4">
                {cv.degrees.map(([degree, field, school, year, documentUrl, schoolUrl], index) => {
                    const Icon = icons[index];
                    return <li key={field} className="relative rounded-2xl border border-outline-variant/60 bg-white px-2 pt-10 pb-5 text-center transition-[border-color,box-shadow] duration-200 hover:border-secondary/35 hover:shadow-sm focus-within:border-secondary/35 focus-within:shadow-sm motion-reduce:transition-none">
                        <span className={`absolute -top-6 left-1/2 grid size-12 -translate-x-1/2 place-items-center rounded-full ring-3 ring-background ${tones[index]}`}>
                            <Icon className="size-5" aria-hidden />
                        </span>
                        <strong className="font-serif text-xl font-semibold text-secondary lg:text-3xl">{degree}</strong>
                        <p className="mt-1 text-sm font-semibold">{field}</p>
                        <p className="mt-2 text-xs"><a className="underline underline-offset-4" target="_blank" rel="noreferrer"
                            href={schoolUrl ?? fr.founder.training.linkHref}>{school}</a> · {year}</p>
                        <a className="mt-3 inline-block text-xs font-semibold text-primary-container underline underline-offset-4"
                           href={documentUrl} target="_blank" rel="noreferrer">
                            {cv.diploma}<span className="sr-only"> {field}</span>
                        </a>
                    </li>;
                })}
            </ul>
            <CvWorkshop />
            <section className="print:hidden">
                <h2 className="text-center font-serif text-3xl font-semibold text-secondary">{cv.skillsTitle}</h2>
                <ul className="mt-7 grid gap-6 sm:grid-cols-2">
                    {cv.skills.map(([verb, description], index) => {
                        const Icon = icons[index];
                        return <li key={verb} className="flex items-start gap-4 leading-relaxed">
                            <Icon aria-hidden className={`size-10 shrink-0 rounded-full p-2.5 ${tones[index]}`} />
                            <p><strong>{verb}</strong> {description}</p>
                        </li>;
                    })}
                </ul>
            </section>
            <div className="print:hidden">
                {[...cv.areas, cv.digital].map(({id, title, degrees, courses, entries}) =>
                    <CvSection key={id} id={id} title={title} color={colors[id]}>
                        <div className="mt-6 grid items-start gap-8 lg:grid-cols-[35%_1fr] lg:gap-12">
                            <div className="rounded-2xl bg-current/5 p-5 sm:p-6">
                                <h3 className="flex items-center gap-2 font-semibold">
                                    <AcademicCapIcon className="size-6 shrink-0" aria-hidden />{cv.trainingTitle}
                                </h3>
                                <Courses courses={[...degreeCourses(degrees), ...courses]} />
                            </div>
                            <div className="lg:pt-6">
                                <h3 className="flex items-center gap-2 font-semibold">
                                    <BriefcaseIcon className="size-5 shrink-0" aria-hidden />{cv.experienceTitle}
                                </h3>
                                <Experiences entries={entries} />
                            </div>
                        </div>
                    </CvSection>)}
                <CvSection id="formations" title={cv.allTrainingTitle} color="text-secondary" defaultExpanded={false}>
                    <div className="mt-6 gap-10 md:columns-2">
                        {[{title: cv.mainDegreesTitle, courses: degreeCourses(cv.degrees)}, ...cv.trainingGroups].map(group =>
                            <div key={group.title} className="mb-6 break-inside-avoid">
                                <h3 className="font-serif text-lg font-semibold">{group.title}</h3>
                                <Courses courses={group.courses} />
                            </div>)}
                    </div>
                </CvSection>
            </div>
            <section className="hidden text-secondary print:block">
                <h2 className="font-serif font-semibold">{cv.experienceTitle}</h2>
                <Experiences entries={cv.printExperiences} />
            </section>
            <PrintFooter page={1} />
        </div>
        <div className="cv-sheet hidden">
            <section className="cv-projects">
                <div className="cv-banner">
                    <Image src="/images/cv-atelier.webp" width={1672} height={941} sizes="480px" loading="eager" alt="" />
                    <div>
                        <h2 className="font-serif font-semibold">{cv.printProjectsTitle}</h2>
                        <p>{cv.bio}</p>
                    </div>
                </div>
                <Experiences entries={cv.printProjects} />
            </section>
            <section className="cv-training">
                <h2 className="font-serif font-semibold text-secondary">{cv.printTrainingTitle}</h2>
                <div className="cv-course-groups">
                    {cv.trainingGroups.map(group =>
                        <div key={group.title}>
                            <h3>{group.title}</h3>
                            <Courses courses={group.courses} />
                        </div>)}
                </div>
            </section>
            <PrintFooter page={2} />
        </div>
        <div className="print:hidden">
            <CtaSection content={{
                eyebrow: fr.cta.eyebrow,
                title: cv.invitation,
                description: cv.prompt,
                quoteCta: cv.message,
                callCta: fr.cta.callCta,
            }}>
                <div className="mt-8 text-sm"><Download /></div>
            </CtaSection>
        </div>
    </article>;
}
