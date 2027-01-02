# Interface translations

The interface's text in each language other than English (WS-005; roadmap phase 1), keyed by the English string as Laravel's JSON translations are. `config('workspace.interface_languages')` lists the languages the interface offers; `tests/Feature/InterfaceLanguageTest.php` fails when a translated string has no entry here, or when an entry drops one of its `:placeholders`.

## Wording

The English follows PSIS in its words and South African English in its spelling (Authorised, not PSIS's Authorized), the AHG's AtoM, which uses the established archival wording (AtoM's, after the ICA standards): for example Log in, Users, Taxonomies, Creator(s), Access points, Physical storage, and the standards' area names (Identity area, Context area). Where PSIS has no string for what a screen says, RelaRiC's own wording stays. One exception: Activities stays. PSIS's nearest term, Functions, names a narrower thing than a RiC activity.

The Afrikaans takes PSIS's translation where it is correct archival Afrikaans, and keeps the correct term where it is not. Examples:
- "Teken uit", not PSIS's "Teken af";
- "Besit" for holdings, not "Stoorplek";
- "gesagsrekord", not "owerheid rekord";
- compounds written together, such as Konteksarea, not "Konteks area".

## af.json (Afrikaans)

- 62 are PSIS's (AtoM's) Afrikaans for PSIS's English, taken where it is correct archival Afrikaans; four were corrected (Address: Adres, not "Addres"; All: Alle, not "Almal"; Description identifier: Beskrywingsidentifiseerder; Clipboard ID: Knipbord-ID), as was the capital W of Bevestig wagwoord. They are AtoM translators' work under the same notice as below.
- 1122 were written for RelaRiC, in its own wording where PSIS has none, for review by Dr Johan Pieterse.
- 27 come from Heratio's `lang/af.json` (heratio-dev `4131171e4`, AGPL-3.0-or-later, Johan Pieterse, Plain Sailing Information Systems), where RelaRiC's English matches Heratio's. Heratio has "Bestuur" for both Admin and Manage; Admin is "Administrasie" here.
- 16 of those 27 are Access to Memory's Afrikaans translation, which Heratio took from AtoM's XLIFF files:

  Change password, Clipboard, Containers, Description, Email, Hierarchy, Home, Identifiers, Language, Password, Places, Search, Settings, created, place, repository.

  They are © Artefactual Systems Inc. and the AtoM translators, under the GNU Affero General Public License 3.0 (https://github.com/artefactual/atom). This notice travels with them.

Heratio's file also has the other strings of Heratio's interface in 68 languages. RelaRiC takes a string from it only when its own English is the same.

## af/validation.php

Laravel's validation messages in Afrikaans, for the rules RelaRiC uses, and the Afrikaans names of the common fields; written for RelaRiC (neither Heratio nor PSIS has them), for review by Dr Johan Pieterse. A rule not listed falls back to Laravel's English.

## Other languages

An institution chooses the languages it offers under Settings, Interface languages: any language with a file here, and English always. Nothing in the code lists them (`App\Support\InterfaceLanguages`). A language is named in itself, from `languages.json`, which is Heratio's list from its culture switcher (heratio-dev `4131171e4`, `ahg-theme-b5`).

The files below hold only the translations PSIS and Heratio already have for RelaRiC's English, word for word: PSIS's (AtoM's) first, then Heratio's. Every other string is shown in English until the language is translated in full. None of them is reviewed. Those from PSIS are AtoM translators' work, © Artefactual Systems Inc. and the AtoM translators, AGPL-3.0; those from Heratio include machine translations made for Heratio.

| Language | Tag | Strings of 1213 |
|---|---|---|
| Oshikwanyama | `kj` | 36 |
| isiNdebele (Northern) / Sindebele | `nd` | 36 |
| isiNdebele (Southern) | `nr` | 126 |
| Sepedi | `nso` | 232 |
| chiShona | `sn` | 36 |
| siSwati | `ss` | 232 |
| Sesotho | `st` | 232 |
| Setswana | `tn` | 230 |
| Xitsonga | `ts` | 225 |
| Umbundu | `umb` | 36 |
| Tshivenda | `ve` | 190 |
| isiXhosa | `xh` | 233 |
| isiZulu | `zu` | 234 |

: Translation files other than Afrikaans

### French, German, Dutch, Spanish and Portuguese

Filled on 21 December 2026 with `bin/lang-machine-fill`, a model reached through the AHG AI gateway. Three sources, in this order:

1. The ICA's own names for RiC's entities and attributes: Spanish from the Spanish RiC-CM 1.0.1, French and German from the labels of RiC-O 1.1 (both CC BY 4.0). They are in `governance/translations/es-ric-cm.json`, `fr-ric-o.json` and `de-ric-o.json`.
2. AtoM's translations, made by people, under the notice above.
3. The machine's, listed in `governance/translations/<tag>-machine.json`. They were checked for placeholders, plurals and stray characters; a second pass of the model then questioned the doubtful ones, and those it found wrong were corrected by hand. They have not been read by a native speaker. A correction goes into the language's file, and the string then leaves the machine's list.

### Portuguese of Brazil (pt-BR)

Added on 27 December 2026 at Dr Johan Pieterse's request, beside the Portuguese of Portugal (`pt`). `bin/lang-pt-br` makes `pt-BR.json` from `pt.json`: it swaps the European words for the Brazilian ones (arquivo for ficheiro, gerenciar for gerir, registro for registo, usuário for utilizador, tela for ecrã, senha for palavra-passe, configurações for definições), keeps the gender right where the noun changes (à tela, o download), and turns "está a fazer" into "está fazendo". The archival terms follow the Brazilian editions of ISAD(G) and ISAAR(CPF) and the Dicionário Brasileiro de Terminologia Arquivística: registro de autoridade, entrada for accession, instrumento de pesquisa, and "coleção, série ou dossiê". Words with an archival meaning are swapped only where the English says what is meant: transferência stays a transfer of records, and becomes download only in a download string; eliminação stays disposal, and excluir is used only for delete. Run the script again after a change to `pt.json`; a correction made by hand in `pt-BR.json` goes into the script's list, or the next run undoes it. Not yet read by a Brazilian archivist.


Until 31 December 2026 `bin/lang-refresh` looked for AtoM's Brazilian XLIFF and Heratio's file under `pt-BR`, but both name it `pt_BR`, so none of AtoM's 1,263 human Brazilian units were read and nothing recorded that the converted strings came from machine Portuguese. Both are fixed: AtoM's Brazilian (254 of RelaRiC's strings) and Heratio's (16) now stand first, and `bin/lang-pt-br` lists every string converted from a machine string of `pt.json` in `governance/translations/pt-BR-machine.json` (7,541), so a person's translation replaces it when it turns up.
### Korean (ko)

Added on 29 December 2026 at Dr Johan Pieterse's request, on relaric-2 for 2.0.0, for the Korean edition of the RIC-01 course. `bin/lang-refresh` builds it like the other languages: AtoM's Korean in PSIS first (translated by people; 217 of RelaRiC's strings), then Heratio's `ko.json` for what AtoM lacks (1,221 strings, most of them made by machine). That gives 1,425 of the strings (1,439 on relaric-2); the rest shows in English. Heratio's machine Korean had archival words wrong (Record as 녹음, an audio recording; Agent as 대리인, a deputy; Turtle as 거북이, the animal; and others): `governance/translations/ko-ric-terms.json` stands before both sources with the terms of the RIC-01-KO course glossary, from the National Archives of Korea's usage. Not yet read by a Korean speaker.

Filled by machine on 31 December 2026, with `bin/lang-machine-fill` through the AHG AI gateway like Greek and Indonesian, after Dr Johan Pieterse found the demonstration's front page showing Korean visitors English (18% translated): 6,368 strings, with the human and course terms above as the glossary, then a second pass of the model, which corrected 617; five strings with Russian or Chinese characters were corrected by hand. 2,736 vocabulary labels by machine too. Until that day `bin/lang-machine-fill` refused every Korean answer, because its check for a foreign script counted Hangul as foreign; it now allows a language its own script, and also refuses Arabic, Hebrew, Devanagari and Thai, after an Arabic word turned up in a Greek string. Korean is now a full language and checked like the others; the machine strings are listed in `governance/translations/ko-machine.json` and have not been read by a Korean speaker.

### Indonesian (id)

Added on 30 December 2026 at Dr Johan Pieterse's request, for the Indonesian edition of the RIC-01 course (Indonesian learners had been registering on Learn). `bin/lang-refresh` builds it like Korean: AtoM's Indonesian in PSIS first (translated by people; 238 of RelaRiC's strings), then Heratio's `id.json` for what AtoM lacks (1,103 strings, most by machine), 1,389 strings in all; the rest shows in English. Heratio's machine Indonesian had archival words wrong (Record as Rekam, the verb; Turtle as Kura-kura, the animal; Authority record as Rekam jejak otoritas): `governance/translations/id-ric-terms.json` stands before both with the 64 terms of the RIC-01-ID course glossary, taken from Indonesian archival law (UU 43/2009, PP 28/2012) and ANRI's usage where they exist (arsip, himpunan arsip, berkas, seri, pencipta, sarana bantu penemuan kembali arsip, lembaga penyimpan arsip). The levels of description have Indonesian labels; other vocabulary labels show in English. Not yet read by an Indonesian archivist.

Filled by machine on 30 December 2026 for 1.12.1, with `bin/lang-machine-fill` through the AHG AI gateway, the same way as French, German, Dutch, Spanish and Portuguese: 6,402 strings, with the human and course terms above as the glossary, so Indonesian is now a full language and is checked like the others. A second pass of the model then read every machine string against its English and corrected those whose meaning was wrong (among them *rekaman*, where the course term is *arsip*). The machine strings are listed in `governance/translations/id-machine.json` and have not been read by an Indonesian speaker; a correction goes into `id.json` and the string leaves that list. From 1.12.2 (31 December 2026) the vocabularies carry Indonesian labels too (`bin/vocab-machine-fill`, 2,734 labels, listed in `governance/translations/id-vocabulary-machine.json`), so field names such as *Cakupan dan isi* (Scope and content) and *Riwayat* (History) are in Indonesian; *jumlah* for extent and *graf* for graph follow the course glossary. Ten strings that AtoM's and Heratio's Indonesian left the same as the English, and that the screen check therefore passed, are set in the course terms (31 December 2026): Clipboard (Papan klip), Log in (Masuk), Log out (Keluar), Error (Kesalahan), Overview (Ikhtisar), Thumbnail (Gambar mini), Watermark (Tanda air), Inherit (Warisi), Node (Simpul) and Path (Jalur).

### Greek (el)

Added on 31 December 2026 at Dr Johan Pieterse's request, for the Greek edition of the RIC-01 course, so its walkthroughs show Greek screens. `bin/lang-refresh` builds it like Indonesian: AtoM's Greek in PSIS first (translated by people; 181 of RelaRiC's strings), then Heratio's `el.json` for what AtoM lacks (1,188 strings), and before both `governance/translations/el-ric-terms.json` with 74 terms from the RIC-01-EL course glossary, which follows the Greek ISAD(G) (ΔΙΠΑΠ), the Greek ISAAR(CPF) and the Ionian University's archival teaching. Some of Heratio's Greek was wrong for archives (Collection as *Συγκέντρωση*, Rights misspelt, Download as an order): the terms file corrects those. The rest, 6,347 strings, was filled by machine with `bin/lang-machine-fill` through the AHG AI gateway, with a second pass of the model over every machine string, which corrected 483 whose meaning was wrong (38 more of its corrections were worse and were set back); the machine strings are listed in `governance/translations/el-machine.json` and have not been read by a Greek speaker. Record is *τεκμήριο* throughout, never *εγγραφή*, which is kept for the authority record (*καθιερωμένη εγγραφή*); graph is *γράφος*, never *γράφημα* (a chart). The levels of description carry Greek labels from the same glossary (fonds *αρχείο*, series *σειρά*, file *φάκελος*, item *τεκμήριο*). The demonstration's own pages have a Greek text, by machine.

### Arabic (ar), and right-to-left screens

Added on 1 January 2027 at Dr Johan Pieterse's request (#86), with the right-to-left layout it needed. A page in a language written right to left carries `dir="rtl"`; which languages those are comes from the CLDR data in PHP's intl (`InterfaceLanguages::direction()`), so no list is kept. The stylesheets use logical properties (`margin-inline-start`, `text-align: start`), so one set of styles serves both directions. Code, IRIs, `rico:` terms and typed addresses stay left to right; an English title or a string not yet translated keeps its own word order; arrows that mean "then" and the chevrons of closed areas and tree branches turn. Four things stay drawn left to right on purpose: the timeline bars (their years run left to right), the collection carousel (its buttons scroll in screen directions), the zoomed image and the 3D loading notice.

`bin/lang-refresh` builds `ar.json` like Korean: AtoM's Arabic in PSIS first (translated by people; 257 of RelaRiC's strings), then Heratio's `ar.json` for what AtoM lacks (1,167), and before both `governance/translations/ar-ric-terms.json` with 18 terms from the RIC-01-AR course glossary, among them its corrections of Heratio's Arabic (Holdings *المقتنيات الأرشيفية*, not property; Identity area *منطقة الهوية*; Group *جماعة*, not *مجموعة*, which is collection). Heratio's Custody and provenance had Chinese characters in it and is set from the glossary (*الحيازة والمنشأ*). That is 1,442 strings. The rest, 6,354 strings, was filled by machine on 2 January 2027 with `bin/lang-machine-fill` through the AHG AI gateway, with a second pass of the model over every machine string, which corrected 326 whose meaning was wrong (4 of its corrections dropped a glossary term and were set back); the machine strings are listed in `governance/translations/ar-machine.json`. Eight plural strings failed twice and show in English. Laravel chooses Arabic's plural by six cases, so a plain "singular|plural" was read back to front (one result in the plural, two in the singular); `bin/lang-refresh` writes every two-form Arabic plural with explicit conditions, `{1} singular|[0,*] plural`, and `tests/Feature/InterfaceLanguageTest.php` checks it. The vocabularies' labels were filled by machine with `bin/vocab-machine-fill` (listed in `governance/translations/ar-vocabulary-machine.json`). None of it has been read by an Arabic-speaking archivist. The demonstration's own pages (its front page, About and the other texts in `resources/demo/translations.json`) have an Arabic text, by machine, from 1.15.1.

Not given a file yet: Kiswahili and Nepali, which have no translation of RelaRiC's English in PSIS or Heratio; and Khoisan, a family of languages rather than one.

## What is checked

`tests/Feature/InterfaceLanguageWordsTest.php` checks every bundled relation phrase, in both directions, and every level of description in each full language (af, de, el, es, fr, id, ko, nl, pt, pt-BR); a word may match the English only when it is the same word in that language (its `SAME` list). The relation phrases are not in `__()` calls, so `bin/lang-refresh` keeps them only because they are in `af.json`: a new bundled relation type needs its phrases there, and in each language's `-ric-*.json` or `-machine.json`. A regional language falls back to its base for vocabulary labels (pt-BR to pt). From 29 December 2026.

- Every string translated into any language has its Afrikaans (`tests/Feature/InterfaceLanguageTest.php`).
- No English on the catalogue screens of a full language (`tests/Feature/EnglishOnScreensTest.php`, from 30 December 2026). It renders a published catalogue in af, de, el, es, fr, id, ko, nl, pt and pt-BR - the catalogue home with its cards and carousel, a search, a fonds with its level, dates, fields and creator, an item, the creator's authority record and Explore the graph's way in - and `bin/english-on-screens` names every visible text (and every aria-label, placeholder, title and alt) that is an interface string in English which the language translates differently or not at all. What is not checked: text inside an element whose `lang` is another language (described data, such as a title written in English); text that is not an interface string, such as an institution's own terms or a demonstration's pages; strings shorter than four letters; screens behind a sign-in; and Korean, which is partial. A word the same in the language goes in the checker's `SAME` list. Twice a day the Live Workspace check runs the same checker on the demonstration's home, a search, a record, its first agent and the explorer page.
- The staff screen Choose the interface languages is rendered in each full language and checked the same way, and each full language is shown to fail on one seeded English string, so the check cannot pass by reading nothing (from 1 January 2027).
- No text in another language's script: every string in `lang/*.json` and every language-tagged vocabulary label may use its own script and none of the others (`tests/Feature/LanguageScriptTest.php`, from 1 January 2027, after two Greek strings carried an Arabic word in 1.13.0). `bin/lang-machine-fill` refuses such text when it fills.
- What is not checked: whether a machine translation is right. Korean, Indonesian and Greek, like the other machine-filled strings, have not yet been read by a person; the checks find English and wrong-script text, not wrong words.
- Twice a day, the Live Workspace check (`.github/workflows/live-check.yml`) reads the graph explorer's names on the demonstration and fails when Afrikaans, German, Spanish, French, Dutch, or either Portuguese names a kind or link in English. Added on 28 December 2026, after five releases in a row fixed such words.
- The explorer is given the language tag in lower case (pt-br), as its library matches it (`tests/Feature/SparqlAndResourceSyncTest.php`).
- Before a release, `bin/lang-refresh --check` fails when a language is behind PSIS's or Heratio's translations.
