type Degree = [degree: string, field: string, school: string, year: string, documentUrl: string, schoolUrl?: string];
export type CvCourse = [date: string, name: string, school: string, url?: string];

const degrees = {
    childhood: ["DUMUSIS", "Petite enfance", "CFMI · Lyon 2", "2018", "https://drive.google.com/file/d/1yHAf-1HSe2LBcfDighbdKnHgkqfVfgVB/view?usp=sharing"],
    music: ["DE", "Formation musicale", "CEFEDEM AuRA", "2015", "https://drive.google.com/file/d/0B2Aq9hKaKZEtRnFZUFhLcUpNUlE/view?usp=sharing&resourcekey=0-GU4o4fmL5WnVL4X0zI3IGQ", "https://cefedem-aura.org/"],
    saxophone: ["DE", "Saxophone", "CEFEDEM AuRA", "2013", "https://drive.google.com/file/d/0B2Aq9hKaKZEtRENqRHV6elJGNkU/view?usp=sharing&resourcekey=0-olm68mtAGJne9nrLaNzq9Q", "https://cefedem-aura.org/"],
    education: ["Licence", "Sciences de l’éducation", "Université Lyon 2", "2014", "https://drive.google.com/file/d/0B5m4nztAEXYOTFZmcTd2S1NJT28/view?usp=sharing&resourcekey=0-T8MS8wjWJWq4FlzSRWuztA", "https://www.univ-lyon2.fr/"],
} satisfies Record<string, Degree>;

const conservatory = {
    period: "2012 – 2017",
    place: "Conservatoire François Mazoyer · Andrézieux-Bouthéon",
    url: "https://www.andrezieux-boutheon.com/fiche-annuaire/conservatoire/",
};
const municipalSchool = {
    place: "École Municipale des Enseignements Artistiques (EMEA) de Saint-Genest-Lerpt",
    url: "https://emea.villesgl.fr/",
};
const communitySchools = {
    period: "2012 – 2016",
    place: "Écoles diverses : Craponne, Décines, Charnay, Bois d'Oingt, et autres communes",
};

const musicCourses: CvCourse[] = [
    ["2009 – 2011", "DEM de saxophone", "CRR de Chambéry", "https://drive.google.com/file/d/0B2Aq9hKaKZEtd25LTHZkbFlTNEt1TEEyWlg5N1NIUQ/view?usp=sharing&resourcekey=0-f9iRaVWNMo8FXecJ-tbKfQ"],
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
    period?: string;
    place?: string;
    url?: string;
    descriptionLink?: {text: string; url: string};
    role: string;
    description: string;
}

const experiences = {
    teaching: {
        ...municipalSchool, role: "Enseignement du saxophone et de la formation musicale",
        description: "J’ai enseigné ces deux disciplines en parallèle de mes fonctions de direction.",
    },
    conservatory: {
        ...conservatory, role: "Assistant d’enseignement artistique",
        description: "Enseignement du saxophone, de la formation musicale et de la musique assistée par ordinateur (MAO).",
    },
    community: {
        ...communitySchools, role: "Saxophone et musiques actuelles",
        description: "Cours de saxophone et de formation musicale en musiques actuelles.",
    },
    independent: {
        period: "Depuis 2017", role: "Musicien intervenant indépendant", place: "Microentreprise · Jardin Sonore",
        description: "Ateliers musicaux en structures de petite enfance, en maternelle et en centre de loisirs, ateliers parents-enfants et temps de formation pour les équipes.",
    },
    earlyYears: {
        ...municipalSchool, period: "2015 – 2020", role: "Interventions en petite enfance",
        description: "Ateliers hebdomadaires en crèches, jardins d’enfants et relais. Ateliers parents enfant et éveil musical dès 2 ans. Création de jardins sonores, d’un festival pour les 0–3 ans et d’ateliers avec des psychomotricien·nes.",
    },
    school: {
        role: "Interventions en milieu scolaire", place: "École Municipale des Enseignements Artistiques (EMEA) de Saint-Genest-Lerpt et école de musique de Craponne",
        description: "Séquences d'enseignement artistique à l'école à deux intervenants, de la maternelle au CM2. Projets numériques, chorale, etc.",
    },
    discovery: {
        ...conservatory, role: "Éveil musical",
        description: "Animation des séances d’éveil au conservatoire ainsi que la formation musicale.",
    },
    teams: {
        role: "Accompagnement des professionnel·les", place: "Jardin Sonore · Tricastin, Décines, Gignac et ESSSE",
        description: "Cocréation de séances avec les professionnel·les, conception et animation de temps de formation autour du jeu musical, du lâcher-prise et de la création de supports audio. Initiation des futur·es éducateur·rices de jeunes enfants à l’intervention musicale.",
    },
    shows: {
        role: "Spectacles jeune public", descriptionLink: {text: "Chant des faunes", url: "https://www.unscarabeedanslapoche.com/le-chant-des-faunes"},
        description: "Cocréation du Chant des faunes avec la compagnie Un Scarabée dans la poche, ainsi que de divers autres spectacles jeune public : L’Atelier de Zouzou, Rêverie sonore en famille, etc.",
    },
    director: {
        ...municipalSchool, period: "2012 – 2021", role: "Directeur du service municipal des enseignements artistiques",
        description: "Création et direction de l’école de musique, danse et théâtre. Encadrement de dix personnes, gestion administrative et communication.",
    },
    coordination: {
        ...conservatory, role: "Coordination pédagogique",
        description: "Direction du département d’éveil et participation à la réorganisation de la formation musicale autour de projets.",
    },
    committee: {
        role: "Pilotage de la formation musicale", place: "Loire",
        description: "Participation aux comités de pilotage départementaux de la formation musicale.",
    },
    sound: {
        period: "2020 – 2022", role: "Objets sonores interactifs", place: "Création pour le jeune public",
        description: "Conception et programmation d’objets qui transforment un geste en son grâce à l’électronique et au protocole MIDI.",
    },
    studio: {
        role: "Création musicale et vidéo", place: "LoopZilla et Mamouth",
        description: "Saxophones et MAO en studio avec LoopZilla. Machines, vidéo et création à l’image avec Mamouth.",
    },
    web: {
        role: "Développement web et mobile", place: "GitHub", url: "https://github.com/e-riff",
        description: "Après trois ans chez illiwap (2022–2025), je suis aujourd’hui lead développeur chez Novaway.",
    },
} satisfies Record<string, CvExperience>;

export const cv = {
    name: "Emeric Riff",
    roles: ["Musicien intervenant", "Spécialiste de la petite enfance", "Professeur de musique", "Coordinateur pédagogique"],
    intro: "Ancien directeur d’établissement d’enseignement artistique, professeur d’éveil musical, de formation musicale et de saxophone, je souhaite aujourd’hui proposer à nouveau mes services au sein d’un conservatoire ou d’une école de musique.",
    earlyYears: "Spécialiste de la petite enfance, je souhaite également contribuer à l’ouverture des établissements d’enseignement artistique aux tout-petits, notamment à travers des ateliers d’éveil musical associant les enfants de 0 à 3 ans et leurs parents.",
    birthDate: "1989-08-03",
    born: "Né le",
    years: "ans",
    location: "Saint-Chamond (42)",
    map: "Ouvrir dans Google Maps",
    about: "Faire connaissance",
    bio: "Saxophoniste, j’aime aussi faire de la musique avec des objets du quotidien. En atelier, un geste d’enfant suffit souvent à lancer un jeu que tout le groupe reprend.",
    photo: "Emeric Riff au ukulélé en atelier",
    birthMusic: "1989 en musique sur Wikipédia",
    diploma: "Voir le diplôme",
    download: "Télécharger mon CV (PDF)",
    contact: "Me contacter",
    message: "M’écrire",
    invitation: "Parlons de votre établissement",
    prompt: "Vous recherchez un enseignant ou souhaitez construire un projet musical avec votre équipe ? Je serais heureux d’en discuter avec vous.",
    degrees: Object.values(degrees),
    trainingTitle: "Formation et diplômes",
    experienceTitle: "Expériences professionnelles",
    printTrainingTitle: "Formations complémentaires",
    allTrainingTitle: "Tous les diplômes et formations",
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
    digital: {
        id: "numerique", title: "Musique et numérique",
        degrees: [],
        courses: digitalCourses,
        entries: [experiences.sound, experiences.studio, experiences.web],
    },
    areas: [
        {
            id: "eveil", title: "Intervention musicale et éveil",
            summary: "En crèche ou en école de musique, la petite enfance est au cœur de ma pratique depuis plus de dix ans. J’interviens auprès des tout-petits et accompagne les équipes pédagogiques dans la construction d’un parcours d’éveil musical cohérent, en y associant pleinement les familles.",
            degrees: [degrees.childhood, degrees.music, degrees.education],
            courses: childhoodCourses,
            entries: [experiences.independent, experiences.earlyYears, experiences.school, experiences.discovery, experiences.teams, experiences.shows],
        },
        {
            id: "enseignement", title: "Enseignement artistique",
            summary: "Éveil, formation musicale, instrument… L’essentiel pour moi reste la pratique collective, l’échange et la création. Faire de la musique ensemble, partager l’instant. Et avec la lutherie électronique, même l’instrument peut s’inventer !",
            degrees: [degrees.saxophone, degrees.music, degrees.education],
            courses: musicCourses,
            entries: [experiences.teaching, experiences.conservatory, experiences.community],
        },
        {
            id: "direction", title: "Direction et coordination pédagogique",
            summary: "Diriger une école d’arts m’a appris l’importance de l’ancrage territorial et de la relation aux publics. Depuis ma licence en sciences de l’éducation, je cultive également un intérêt particulier pour l’ingénierie de formation et la conception de projets pédagogiques.",
            degrees: [degrees.education],
            courses: managementCourses,
            entries: [experiences.director, experiences.coordination, experiences.committee],
        },
    ],
    printExperiences: [
        experiences.independent,
        {
            ...experiences.director,
            description: "Direction d’une équipe de dix personnes (musique, danse et théâtre). Enseignement du saxophone et de la formation musicale. Interventions scolaires jusqu’au CM2 et en petite enfance (2015–2020).",
        },
        {
            ...experiences.conservatory,
            description: "Saxophone, formation musicale, éveil et MAO. Direction du département d’éveil et réorganisation de la formation musicale par projets.",
        },
        {...experiences.community, description: "Cours de saxophone, formation musicale, éveil et interventions scolaires du CP au CM2."},
    ],
    printProjectsTitle: "Création et transmission",
    printProjects: [
        experiences.committee, experiences.teams, experiences.shows,
        experiences.sound, experiences.studio, experiences.web,
    ],
};
