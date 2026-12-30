type Degree = [degree: string, field: string, school: string, year: string, documentUrl: string, schoolUrl?: string];
export type CvCourse = [date: string, name: string, school: string, url?: string];

const degrees = {
    childhood: ["DUMUSIS", "Petite enfance", "CFMI · Université Lyon 2", "2018", "https://drive.google.com/file/d/1yHAf-1HSe2LBcfDighbdKnHgkqfVfgVB/view?usp=sharing"],
    music: ["DE", "Formation musicale", "CEFEDEM AuRA", "2015", "https://drive.google.com/file/d/0B2Aq9hKaKZEtRnFZUFhLcUpNUlE/view?usp=sharing&resourcekey=0-GU4o4fmL5WnVL4X0zI3IGQ", "https://cefedem-aura.org/"],
    saxophone: ["DE", "Saxophone", "CEFEDEM AuRA", "2013", "https://drive.google.com/file/d/0B2Aq9hKaKZEtRENqRHV6elJGNkU/view?usp=sharing&resourcekey=0-olm68mtAGJne9nrLaNzq9Q", "https://cefedem-aura.org/"],
    education: ["Licence", "Sciences de l’éducation", "Université Lyon 2", "2014", "https://drive.google.com/file/d/0B5m4nztAEXYOTFZmcTd2S1NJT28/view?usp=sharing&resourcekey=0-T8MS8wjWJWq4FlzSRWuztA", "https://ispef.univ-lyon2.fr/"],
} satisfies Record<string, Degree>;

const conservatory = {
    name: "Conservatoire François Mazoyer", period: "2012–2017",
    url: "https://www.andrezieux-boutheon.com/fiche-annuaire/conservatoire/",
};
const emea = {name: "EMEA Saint-Genest-Lerpt", url: "https://emea.villesgl.fr/"};
const school = {...emea, period: "2015–2021"};
const teachingPlaces = [school, conservatory, {name: "Écoles de musique diverses", period: "2012–2019"}];
const earlyYears = {...emea, period: "2015–2020"};
export const jardinSonore = {name: "Jardin Sonore", url: "https://jardin-sonore.fr/"};
const jardin = {...jardinSonore, period: "Depuis 2017"};

const musicCourses: CvCourse[] = [
    ["", "Jazz et musiques actuelles", "Jazz Action Valence", "https://www.jazzactionvalence.com/presentation"],
    ["", "Jazz · 2ᵉ cycle", "CRR des Pays de Savoie"],
    ["2009 – 2011", "DEM de saxophone", "CRR des Pays de Savoie", "https://drive.google.com/file/d/0B2Aq9hKaKZEtd25LTHZkbFlTNEt1TEEyWlg5N1NIUQ/view?usp=sharing&resourcekey=0-f9iRaVWNMo8FXecJ-tbKfQ"],
];
const onlineCourses: CvCourse[] = [
    ["2016", "The Blues", "University of Rochester", "https://drive.google.com/file/d/0B2Aq9hKaKZEtajRWOU1DclFVVWs/view?usp=sharing&resourcekey=0-4_5b6szdFvgjbkL6QUIGeA"],
    ["Coursera", "Jazz Improvisation", "Berklee College of Music", "https://www.coursera.org/account/accomplishments/certificate/RN2K7CRZHM"],
];
const childhoodCourses: CvCourse[] = [
    ["Nov. 2019", "Développement psychologique de l’enfant", "Université de Genève · Coursera", "https://drive.google.com/file/d/1AgG3T-83tey2XPFdR9jUnj7XYk88duyF/view?usp=sharing"],
];
const managementCourses: CvCourse[] = [
    ["Juil. 2018", "Les fondamentaux de la fonction publique territoriale", "CNFPT · MOOC France Université Numérique", "https://drive.google.com/file/d/1ekvHqUtxRnAsxr-vcD32y__dMy5awURw/view?usp=sharing"],
    ["Oct. 2017", "Nouveaux publics, nouveaux territoires et transmission musicale", "CNFPT · Voiron", "https://drive.google.com/file/d/1q5fhBQFGHLQ_79pMPQIbEXIZsDv-CWYM/view?usp=sharing"],
    ["Mars 2017", "La fonction de directeur·rice d’établissement d’enseignement artistique", "CNFPT · Lyon · 12 h", "https://drive.google.com/file/d/0B2Aq9hKaKZEtZ2hIYUtGODBWRGM/view?usp=sharing&resourcekey=0-WoOsgkvfY81CZMRgsw3YrQ"],
];
const digitalCourses: CvCourse[] = [
    ["2021", "Titre de développeur web et mobile", "Wild Code School"],
    ["2021", "Internet of Things with Microcontrollers", "Inria · France Université Numérique", "https://drive.google.com/file/d/1dXGOkZSjJ3g49ylsSPqh0fTDp-75hH5i/view?usp=sharing"],
];

export interface CvExperience {
    role: string;
    places: {name: string; period?: string; url?: string}[];
    description: string;
    summary?: string;
    note?: string;
    projects?: {name: string; url: string}[];
    photo?: {src: string; alt: string; position?: string; credit?: string};
    repertoire?: {name: string; url?: string; detail: string}[];
}

const experiences = {
    awakening: {
        role: "Éveil et intervention musicale en petite enfance", places: [jardin, earlyYears, conservatory],
        summary: "En école de musique, je conçois des cycles d’éveil dès l’âge d’un an et j’interviens aussi en structure petite enfance, en centre social et en médiathèque.",
        description: "J’anime des ateliers réguliers d’éveil musical en école de musique et en structure d’accueil de la petite enfance. J’interviens aussi dans les centres sociaux et les médiathèques du territoire. Pour les écoles de musique, je conçois des cycles dès l’âge d’un an.",
        note: "Dans ce cadre, les cours d’éveil sont comptabilisés au titre de la formation musicale pour les subventions départementales de la Loire.",
    },
    families: {
        role: "Ateliers parents-enfants et médiation culturelle", places: [jardin, earlyYears],
        summary: "À Saint-Genest-Lerpt, les ateliers parents-enfants et le festival que j’ai créé pour les 0–3 ans invitent les familles à faire de la musique ensemble dès la première année.",
        description: "J’anime des ateliers parents-enfants en école de musique et en structure d’accueil de la petite enfance. À Saint-Genest-Lerpt, j’ai aussi créé un festival dédié aux 0–3 ans. Dès la première année, ces rendez-vous réguliers permettent aux familles de prendre leur place dans la vie du conservatoire. Faire de la musique ensemble, c’est tisser des liens et donner aux familles l’envie de revenir.",
    },
    teams: {
        role: "Formation et accompagnement des professionnels",
        places: [{...jardinSonore, period: "Depuis 2018"}, {name: "Établissements divers", period: "Depuis 2018"}],
        summary: "À Gignac et dans le Tricastin, j’ai formé des professionnels à l’éveil musical et j’ai accompagné de futurs éducateurs à l’ESSSE.",
        description: "J’ai notamment initié des professionnels de la petite enfance à l’éveil musical lors de temps forts organisés par des communautés de communes, à Gignac et dans le Tricastin. À l’École Santé Social Sud Est (ESSSE), j’ai accompagné de futurs éducateurs de jeunes enfants dans la découverte de l’intervention musicale.",
    },
    school: {
        role: "Interventions en milieu scolaire", places: [earlyYears, {name: "École de musique de Craponne", period: "2014–2015"}],
        summary: "De la maternelle au CM2, je mène des projets de création musicale en classe, seul ou en binôme.",
        description: "De la maternelle au CM2, je mène des projets artistiques en classe, seul ou en binôme. Je conçois des séquences pédagogiques autour de la pratique musicale, de la création et de l’usage des outils numériques.",
    },
    shows: {
        role: "Spectacles jeune public",
        photo: {src: "/images/cv-faunes.jpg", alt: "Mathilde Dambricourt et Emeric Riff sur scène dans Le Chant des faunes", credit: "© Lucile Lapierre"},
        places: [],
        summary: "Je mêle danse, théâtre, saxophone et création sonore dans des spectacles pour les familles.",
        description: "Sur scène, je mêle danse, théâtre, saxophone et création sonore sur machines. En 2019, j’ai cocréé Le Chant des faunes avec Mathilde Dambricourt, au sein de la Cie Un Scarabée dans la poche. J’ai aussi créé L’Atelier de Zouzou et Rêverie sonore, une sieste sonore en famille.",
        projects: [{name: "Découvrir Le Chant des faunes", url: "https://www.unscarabeedanslapoche.com/le-chant-des-faunes"}],
    },
    stage: {
        role: "Jazz et musiques actuelles",
        photo: {src: "/images/cv-concert.jpg", position: "center 37%", alt: "Emeric Riff au saxophone aux côtés d’un guitariste en concert"},
        places: [],
        summary: "J’ai joué dans des groupes de jazz et de musiques actuelles sur scène et en studio.",
        description: "J’ai joué dans de nombreux groupes de jazz et de musiques actuelles, sur scène et en studio.",
        repertoire: [
            {name: "Let’s Goldman", url: "https://panelproduction.fr/groupes/let-s-goldman", detail: "Variété · saxophones et piano"},
            {name: "Mamouth", detail: "Post-rock · MAO et saxophone"},
            {name: "Loopzilla", url: "https://open.spotify.com/artist/2mOrtxmRtGFGXzMcDL5zKJ", detail: "Saxophones"},
        ],
    },
    instruments: {
        role: "Des arts de rue aux jardins sonores",
        photo: {src: "/images/ateliers/bebe-mandoline.webp", position: "center 27%", alt: "Un enfant explore les cordes de la mandoline en atelier"},
        places: [],
        summary: "De la fanfare aux ateliers pour tout-petits, je passe du saxophone au ukulélé et aux objets du quotidien.",
        description: "Au fil des rencontres et des projets, j’ai acquis une grande expérience en fanfare et en musique de rue. Je me suis également essayé au tango (bandonéon), au bluegrass et à la musique irlandaise (mandoline).\n\nAvec les tout-petits, je joue du ukulélé et je fais sonner toutes sortes d’objets du quotidien.",
    },
    saxophone: {
        role: "Enseignement du saxophone",
        places: teachingPlaces,
        summary: "Dans les écoles de la Loire, du Rhône et de l’Isère, mes élèves abordent au saxophone le classique et les musiques actuelles à travers des projets collectifs.",
        description: "Dans les écoles de musique de la Loire, du Rhône et de l’Isère, j’explore avec mes élèves des répertoires allant du classique aux musiques actuelles. Au saxophone comme dans les autres disciplines, je conçois les cursus en lien avec le projet pédagogique de chaque établissement. Dès que possible, je m’appuie sur la pratique collective et la pédagogie de projet.",
    },
    music: {
        role: "Formation musicale", places: teachingPlaces,
        summary: "Dès l’éveil, les élèves transforment les sons et inventent ensemble, puis apprennent à nommer les notions musicales à partir de ce qu’ils jouent.",
        description: "Pour moi, la formation musicale est au cœur du cursus. C’est une pratique collective commune à tous les élèves. Dès le plus jeune âge, en éveil musical, j’invite les enfants à explorer les sons, à les transformer et à créer ensemble. Au fil des années, nous prenons le temps d’analyser ce que nous créons ou jouons, de nommer les notions abordées et de les relier entre elles.",
    },
    computerMusic: {
        role: "Musique assistée par ordinateur (MAO)", places: [conservatory, school],
        summary: "J’ai initié les élèves à la création sonore sur ordinateur et aux instruments électroniques.",
        description: "Assistant d’enseignement artistique au CRC d’Andrézieux-Bouthéon, j’ai conçu et animé des cours de MAO. À Saint-Genest-Lerpt, j’ai poursuivi cet enseignement en l’intégrant aux cours de formation musicale. Les élèves y exploraient la création sonore (paramètres du son, effets…) et s’initiaient aux lutheries électroniques.",
    },
    director: {
        places: [school], role: "Directeur du service municipal des enseignements artistiques",
        summary: "J’ai créé et dirigé l’EMEA de Saint-Genest-Lerpt, où j’ai encadré une équipe de dix personnes.",
        description: "J’ai créé et dirigé l’École municipale des enseignements artistiques (EMEA), inscrite dans le schéma départemental de la Loire. J’y ai encadré une équipe de dix personnes et assuré la gestion administrative et pédagogique, la communication et les relations avec les familles.\nEn musique, en danse et en théâtre, nous avons privilégié les pratiques collectives et la pédagogie de projet. Le coenseignement tenait une place centrale : plusieurs enseignants animaient ensemble un même cours collectif.\nJ’ai développé les interventions en petite enfance et en milieu scolaire, créé un festival pour les 0–3 ans et organisé des masterclasses dans le cadre de la saison culturelle.",
    },
    coordination: {
        places: [conservatory, school], role: "Coordination pédagogique",
        summary: "J’ai dirigé le département d’éveil du conservatoire et contribué à réorganiser la formation musicale autour de projets.",
        description: "Au CRC d’Andrézieux-Bouthéon, j’ai dirigé le département d’éveil et contribué à réorganiser la formation musicale autour de projets. À Saint-Genest-Lerpt, j’ai aussi participé aux comités de pilotage de la formation musicale pour le département de la Loire.",
    },
    sound: {
        role: "Objets sonores interactifs", places: [emea, jardinSonore, {name: "Cie Un Scarabée dans la poche"}],
        projects: [
            {name: "Table lumineuse MIDI", url: "https://github.com/e-riff/table-lumineuse"},
            {name: "Déclencheur MIDI du Chant des faunes", url: "https://github.com/e-riff/Midi-Faunes"},
        ],
        summary: "Depuis 2018, je conçois et programme des objets sonores pour les ateliers et les spectacles.",
        description: "Depuis 2018, je conçois et programme des objets sonores numériques et interactifs. À l’école, les enfants peuvent modifier le rythme ou la hauteur des sons. Pour les tout-petits, j’ai créé des objets visuels et sonores à explorer dans les jardins sonores. Pour les spectacles de la compagnie Un Scarabée dans la poche, j’ai créé des déclencheurs et des objets interactifs. Je travaille principalement avec des microcontrôleurs (Arduino, ESP) et des cartes Raspberry Pi, le langage C et les protocoles MIDI et DMX.",
    },
    web: {
        role: "Développement web et mobile",
        places: [
            {name: "illiwap", period: "2022–2025", url: "https://www.illiwap.com/fr"},
            {name: "Novaway", url: "https://www.novaway.fr/"},
        ],
        projects: [
            {...jardinSonore, name: "Site de Jardin Sonore"},
            {name: "Site de Panel Production", url: "https://panelproduction.fr/"},
            {name: "Mon profil GitHub", url: "https://github.com/e-riff"},
        ],
        description: "Lead développeur chez Novaway, je conçois et maintiens des sites et des applications web.",
    },
} satisfies Record<string, CvExperience>;

export const cv = {
    name: "Emeric Riff",
    role: "Professeur de musique, spécialiste de l’éveil musical, du saxophone et de la petite enfance",
    intro: "Musicien, pédagogue et intervenant, je souhaite proposer mes services aux écoles de musique et conservatoires pour y enseigner, développer des ateliers d’éveil musical et proposer des séances parent-enfant.",
    birthDate: "1989-08-03",
    born: "Né le",
    years: "ans",
    location: "Saint-Chamond (42)",
    map: "Ouvrir dans Google Maps",
    about: "Faire connaissance",
    photo: "Emeric Riff au ukulélé en atelier",
    birthMusic: "1989 en musique sur Wikipédia",
    diploma: "Voir le diplôme",
    fullResume: "Retrouvez mon CV complet en ligne",
    download: "Télécharger mon CV (PDF)",
    email: "contact@jardin-sonore.fr",
    contact: "Me contacter",
    message: "M’écrire",
    invitation: "Parlons de votre établissement",
    prompt: "Vous recherchez un enseignant ou souhaitez construire des ateliers réguliers d’éveil musical avec votre équipe ? Je serais heureux d’en discuter avec vous.",
    degrees: Object.values(degrees),
    trainingTitle: "Formation et diplômes",
    experienceTitle: "Expériences professionnelles",
    printTrainingTitle: "Sélection de formations complémentaires",
    printCourses: [...childhoodCourses, ...musicCourses],
    allTrainingTitle: "Formations complémentaires",
    mainDegreesTitle: "Diplômes principaux",
    trainingGroups: [
        {title: "Petite enfance", courses: childhoodCourses},
        {title: "Pratique musicale", courses: [...musicCourses, ...onlineCourses]},
        {title: "Direction et politiques culturelles", courses: managementCourses},
        {title: "Développement et électronique", courses: digitalCourses},
    ],
    explore: "Explorez mon parcours en sélectionnant un objet",
    close: "Fermer la fiche",
    more: "Voir mes expériences",
    skillsTitle: "Compétences clés",
    skills: [
        ["Enseigner", "l’éveil musical, la formation musicale et le saxophone en privilégiant la pratique collective et la pédagogie de projet. Apprendre en faisant de la musique ensemble."],
        ["Défendre une conception de l’éveil musical", "comme discipline à part entière, favorisant le développement de l’enfant et l’implication des familles dans la pratique musicale et la vie de l’établissement."],
        ["Accompagner", "les apprenant·es, les familles, les équipes enseignantes et les professionnel·les de la petite enfance pour faire de la musique une pratique quotidienne."],
        ["Concevoir et coordonner", "des projets pédagogiques et des actions de formation à partir des besoins des équipes et des publics accueillis."],
    ],
    artistic: {
        id: "artistique", title: "Parcours artistique",
        entries: [experiences.shows, experiences.stage, experiences.instruments],
    },
    digital: {
        id: "numerique", title: "Musique et numérique",
        degrees: [],
        courses: digitalCourses,
        entries: [experiences.sound, experiences.web],
    },
    areas: [
        {
            id: "eveil", title: "Éveil musical et interventions", label: "Éveil musical",
            summary: "C'est le coeur de mon expérience. Dans de nombreuses écoles et avec le Jardin Sonore, j’anime des ateliers en petite enfance et j'ai créé un festival pour les 0–3 ans. Je conçois aujourd’hui des cycles d’éveil musical avec les équipes et les familles.",
            degrees: [degrees.childhood, degrees.music, degrees.education],
            courses: childhoodCourses,
            entries: [experiences.awakening, experiences.families, experiences.teams, experiences.school],
        },
        {
            id: "enseignement", title: "Enseignement artistique", label: "Enseignement",
            summary: "Éveil, formation musicale, instrument… L’essentiel pour moi reste la pratique collective, l’échange et la création. Faire de la musique ensemble, partager l’instant. Et avec la lutherie électronique, même l’instrument peut s’inventer !",
            degrees: [degrees.saxophone, degrees.music, degrees.education],
            courses: musicCourses,
            entries: [experiences.saxophone, experiences.music, experiences.computerMusic],
        },
        {
            id: "direction", title: "Direction et coordination pédagogique", label: "Direction",
            summary: "Diriger une école d’arts m’a appris l’importance de l’ancrage territorial et de la relation aux publics. Depuis ma licence en sciences de l’éducation, je cultive également un intérêt particulier pour l’ingénierie de formation et la conception de projets pédagogiques.",
            degrees: [degrees.education],
            courses: managementCourses,
            entries: [experiences.director, experiences.coordination],
        },
    ],
};
