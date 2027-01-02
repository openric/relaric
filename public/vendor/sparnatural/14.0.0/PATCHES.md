# Changes RelaRiC makes to Sparnatural 14.0.0

`sparnatural.js` is the upstream build with one change, made on 2 January 2027 (openric/relaric#90).

Sparnatural carries its own wording (buttons, placeholders, widget text) in English and French only, and chooses between them in one line:

    Op=function(){"fr"===o().language?b.init("fr"):b.init("en")}

In RelaRiC that line is:

    Op=function(){var t=window.RelaricSparnaturalLabels;t?(b.i18nLabelsResources.relaric=Object.assign({},b.i18nLabelsResources.en,t),b.init("relaric")):"fr"===o().language?b.init("fr"):b.init("en")}

When the page sets `window.RelaricSparnaturalLabels` (the graph explorer does, in every interface language but English and French, from its translated strings), Sparnatural uses those labels, falling back to its English for any it is not given. Without it, Sparnatural behaves as upstream.

On an upgrade of Sparnatural, find the same line in the new build and make the same change, or drop it if upstream has gained a way to pass labels in.
