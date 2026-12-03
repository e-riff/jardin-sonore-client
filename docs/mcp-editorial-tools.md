# Articles et blocs de newsletter par MCP

Les outils décrivent leurs champs dans `tools/list`. Ce guide complète ces schémas avec des exemples. Les identifiants et révisions doivent toujours venir des lectures du connecteur ; les valeurs d’exemple ne désignent pas des données réelles.

## Articles : capacités et limites

| Outil | Usage |
| --- | --- |
| `search_articles` | Recherche par titre/résumé, état `all`, `draft` ou `published`, limite de 1 à 50. |
| `get_article` | Lecture complète, avec `revision` et `editable`. |
| `create_article_draft` | Création non publiée ; `requestId` stable obligatoire. |
| `update_article_draft` | Modification d’un brouillon avec `articleId` et dernière `revision`. |
| `withdraw_article` | Dépublication uniquement à la demande explicite de l’utilisateur, avec révision. |
| `upload_article_image` | Upload JPEG, PNG ou WebP, au maximum 5 Mio décodés, via `imageBase64` et `filename`. |

Aucun outil ne publie ni ne supprime. Toute modification d’un article publié est refusée : ne jamais le dépublier automatiquement pour contourner ce refus. La publication et la relecture restent dans le backoffice.

Les écritures articles nécessitent le verrou global d’écriture MCP **et** `MCP_ARTICLE_WRITE_ENABLED=1`. Ce second verrou est désactivé par défaut. Les lectures restent accessibles avec l’authentification MCP habituelle. Le déploiement de ce lot nécessite la migration `Version20261202140941` pour la déduplication des créations ; elle ne contient aucune donnée éditoriale.

Après une interruption, répéter la création avec le même `requestId` et les mêmes données : cela retourne le même article. Un contenu différent avec le même identifiant est refusé. Pour modifier ensuite, lire l’article et utiliser sa révision. En cas de conflit, relire avant de préparer la modification, sans écraser automatiquement le contenu concurrent.

Les champs omis lors d’une modification sont conservés. Les tableaux `blocks` et `sources`, lorsqu’ils sont fournis, remplacent **toute** leur collection ; conserver les éléments encore souhaités. Le slug, une fois attribué, reste fixe, même après dépublication. Le seul `type` disponible en V1 est `article`.

## Mise en forme commune

Les zones riches des articles et des campagnes acceptent du texte ou ce sous-ensemble HTML :

```html
<strong>Gras</strong>, <em>italique</em><br>
<a href="https://example.org/ressource">Une ressource</a><br>
<span style="color:#A64D43;">Terracotta</span>
<span style="color:#692019;">Rouge sombre</span>
<span style="color:#47664B;">Vert</span>
```

`b` et `i` sont normalisés en `strong` et `em`. Les couleurs RGB équivalentes sont acceptées, mais préférer les codes hexadécimaux ci-dessus. Le style d’un `span` doit contenir **uniquement** `color` : pas de taille, police, classe, fond ou autre propriété CSS. Les liens acceptent seulement des URL absolues HTTP(S) sans identifiants intégrés ; le serveur applique leur présentation. Les sauts de ligne peuvent utiliser `<br>` ou un retour à la ligne.

Le serveur filtre le HTML. Ne pas envoyer de script, iframe, SVG, image HTML ou mise en page complète. Utiliser les blocs image pour les images, les blocs liste pour les listes et les blocs titre pour les intertitres. Les balises `p`/`div` ne constituent pas une garantie d’espacement : séparer les paragraphes en blocs ou utiliser `<br>`. Ne pas utiliser Markdown pour demander la mise en forme au MCP.

## Blocs et images des articles

`blocks` contient jusqu’à 100 blocs dans leur ordre d’affichage :

| `kind` | Champs |
| --- | --- |
| `text` | `text` riche |
| `heading` | `text`, converti en texte simple pour l’intertitre |
| `image` | `image` URL HTTP(S), `alt` description |
| `split` | `text` riche, `image`, `alt` |
| `quote` | `text` riche, `attribution` en texte simple |
| `list` | `items`, tableau de textes riches (100 éléments maximum) |

Pour une image, envoyer ses véritables octets encodés en Base64, sans préfixe `data:`. Réutiliser l’URL retournée par `upload_article_image` dans `coverImage` ou dans `image`. Ne pas inventer le Base64 ni envoyer un chemin de fichier local. L’upload seul ne modifie aucun article : rattacher ensuite l’image à un brouillon. Décrire le contenu utile dans `coverAlt` ou `alt`.

Exemple de création :

```json
{
  "requestId": "article-presence-musicale-v1",
  "title": "Composer le temps d’une présence musicale",
  "type": "article",
  "author": "Emeric RIFF",
  "summary": "Une réflexion sur les temporalités de la rencontre musicale en petite enfance.",
  "blocks": [
    {"kind": "text", "text": "Prendre le temps de <strong>l’écoute</strong>."},
    {"kind": "heading", "text": "Le temps de la rencontre"},
    {"kind": "list", "items": ["Observer le groupe", "<span style=\"color:#47664B;\">Adapter la durée</span>"]}
  ],
  "sources": [{"label": "Auteur, titre du livre, éditeur, année"}]
}
```

Une source peut avoir seulement `label` : `url` est facultative (omise, vide ou `null`). Ajouter uniquement des références vérifiées ; une référence provisoire doit être identifiée comme telle. Les sources n’ont pas besoin d’être des liens web.

`seoTitle` et `seoDescription` sont facultatifs. Viser un titre clair d’environ 50–60 caractères et une description utile d’environ 140–160 caractères : repères éditoriaux, pas garanties d’affichage Google ni limites de validation. Le résumé décrit le contenu pour les listes ; il n’a pas à recopier la description SEO. Une couverture peut être retirée avec `coverImage: null`.

## Newsletters et démarchages

`create_mailing_draft` exige `campaignType: "newsletter"` ou `"outreach"`, ainsi que `requestId`, `internalTitle`, `emailSubject` et `publicTitle`. Choisir explicitement le type demandé. Les campagnes newsletter utilisent leur audience réservée. Les outils préparent des brouillons ; ils n’envoient ni ne programment de campagne.

Privilégier `structuredContent` avec `version: 1` et `sections`. Sections newsletter : `editorial`, `monthly_idea`, `jardin_sonore`, `recommendations`. Sections démarchage : `proposal`, `approach`, `recommendations`. Chaque section contient `enabled` et `blocks`. Les recommandations utilisent leur outil de catalogue dédié et un tableau `blocks` vide.

Chaque bloc de campagne possède un `id` stable (1 à 64 lettres/chiffres/tirets) et un `kind` : `paragraph`, `image`, `split`, `quote`, `list` ou `article`. Les blocs non image demandent `text` à la création. À la modification, les sections omises sont conservées ; les blocs d’une section fournie sont remplacés par la liste fournie. Conserver les identifiants et le type des blocs existants. Pour une campagne déjà structurée, modifier `structuredContent`, pas les anciens champs `mainText` ou `introBlocks`.

Exemple de section éditoriale (remplacer `123` par un identifiant obtenu avec `search_articles`, état `published`) :

```json
{
  "version": 1,
  "sections": {
    "editorial": {
      "enabled": true,
      "blocks": [
        {"id": "article-du-mois", "kind": "article", "articleId": 123, "showCover": true, "text": "Ce mois-ci, j’ai envie de partager avec vous une réflexion sur <strong>le temps de la rencontre</strong>."},
        {"id": "citation", "kind": "quote", "text": "Une citation dont la source a été vérifiée.", "attribution": "Auteur et référence"},
        {"id": "pistes", "kind": "list", "ordered": false, "text": "Une première piste<br>Une seconde piste"}
      ]
    }
  }
}
```

Le bloc article accepte une introduction personnelle, distincte du résumé. Le serveur récupère titre, URL et couverture depuis l’article publié : ne pas fabriquer `articleTitle`, `articleUrl`, `coverImage` ou `coverAlt`. `showCover` permet de masquer sa couverture. Si l’article est dépublié avant envoi, le rendu retire son lien et sa couverture, en conservant l’introduction. Les campagnes déjà terminées conservent leur instantané historique.

Une liste de campagne utilise `text` avec un élément par ligne (`<br>` conseillé), et `ordered: true` pour la numérotation. C’est différent de la liste d’un article, qui utilise un tableau `items`.

Pour les blocs de campagne `image` et `split`, fournir `imageBase64` et `filename` directement dans le bloc, puis `imageAlt` (ou `imageDecorative: true` si réellement décorative). Un bloc `split` exige aussi `imageSide: "left"` ou `"right"`. Ne pas fournir une nouvelle URL/valeur `imagePath` : ce champ ne peut que conserver le chemin déjà attaché au même bloc. Lors d’une édition, garder les blocs image existants dans la collection ; les nouveaux uploads sont nettoyés si la sauvegarde échoue.
