---
title: 3D models
category: Describing
order: 60
routes: models.*, instantiations.show, discover.models.*
adapted_from: 3d-model-viewer-user-guide.md
---

# 3D models

A 3D model is a file of an instantiation, like a scan or a recording: upload it on the description's page as any other file. It is kept exactly as it came, with its SHA-256 and its PRONOM format.

## Formats

| Received as | Shown as |
| --- | --- |
| GLB (binary glTF) | Itself |
| glTF, in a ZIP with its `.bin` file and textures | A GLB Blender makes |
| OBJ, in a ZIP with its `.mtl` file and textures, or alone | A GLB Blender makes |
| STL, PLY, USDZ | A GLB Blender makes |
| A Gaussian splat (`.splat`, `.ksplat`, or a PLY of splats) | The splat viewer |

: 3D formats and how they are shown

Blender also renders a thumbnail, so the model shows in lists, search results, IIIF and offline catalogues. A model larger than 25 MB gets no viewing copy: it stays a download for those who may receive masters. Where Blender is not installed a GLB is still shown, and the other formats are kept as downloads.

What the model is made of (its vertices, faces, textures, materials, animations and dimensions) is read from the master when it arrives. It is shown on the model's page and kept with its preservation metadata as PREMIS significant properties.

## Looking at a model

Drag to turn the model, pinch or scroll to zoom. On a keyboard, select the model, then use the arrow keys. A reader who asks their system for reduced motion sees no turning by itself and no animation playing.

Under the model, **Views, measuring and cross-section** holds:

- **Saved views**: views published for everyone, and, signed in, your own. **Save this view** keeps the one you are looking at.
- **Link to this view**: copies a link that opens the model at the angle, distance and animation you see now.
- **Measure**: click two points on the model; the distance is in the model's units, which for a glTF are metres.
- **Cross-section**: a slice through the model along X, Y or Z, moved with the slider.

A model with animations shows a player: play and pause, the animation to play, and where in it.

On an Android phone or tablet, a model can be placed in the room in augmented reality where its settings allow it. iPhone and iPad need a USDZ copy, which RelaRiC does not make yet.

## How a model is shown

Who may change a description opens **How the model is shown, and its hotspots** under the model. Each setting left empty is as the institution's defaults say: turning by itself and how fast, the starting view and the closest and farthest, the field of view, brightness, shadow, background colour, neutral lighting, and augmented reality (on or off, on the floor or a wall, at its real size or not).

The institution's defaults are under **Admin**, **3D models**, for who may manage the institution. Left empty there, each keeps RelaRiC's own default. The background's own default is a slate grey, on which both pale and dark objects stand out.

## Floating, scroll-in and View in your room

Under **Presentation** in the same settings, a model can be shown three ways:

- **Standard viewer**: in its frame, as before.
- **Floating above the page**: no frame or background. The model rises and falls slowly and turns, and a shadow stays on the floor below it, growing fainter and softer as the model rises. A **Pause motion** button stops it.
- **Scroll-in**: the model grows and comes forward as the reader scrolls to it, then settles. It can grow from smaller, or rise from below as well.

How high it rises, how long one rise and fall takes, how fast it turns, the shadow and its darkness, and the size scroll-in starts at are all settings, for one model or as the institution's defaults. A reader whose device asks for less motion sees the model still, whichever mode is set.

Where augmented reality is on and the model is published, a reader on a computer sees **View in your room**. It shows a QR code; scanned with a phone, it opens the model on the phone straight into augmented reality. A phone or tablet does not need the code: it shows its own **View in your room** button. The QR code can be turned off; it is never offered for a model that is not yet public, since the phone is not signed in.

## View in headset

In the browser of a WebXR headset, such as Meta Quest or Apple Vision Pro, a 3D model or a Gaussian splat shows **View in headset**. Other browsers never show the button. The headset page shows the object life-size in front of the visitor, who can walk around it. Holding the trigger (or pinching) grabs and turns it, both hands resize it, the grip button switches between life-size and enlarged, the thumbstick spins it, and A or X shows or hides the hotspots as labels.

Its size comes from the measurements in the description: the instantiation's **Carrier extent** first, else the record's **Extent and medium**, written as, for example, `1 box, 32 x 20 x 11 cm` or `H 32 x W 20 x D 11 cm` (height, width, depth). A count of boxes or files is not taken as a size. With no size there, it is shown at the scale stored in the model file, and the page says so. **Offer View in headset** and how many times **Enlarge** makes it are in the Presentation settings. The public see only published models; staff see their own.

## Window mode and 3D kiosks

**Window mode** opens a model or splat full screen from its record. Visitors can turn on head tracking, and the browser's camera then follows their head: the view shifts as they move, as if the screen were a window and the object stood just in front of it. The camera picture is used only in the browser to find the visitor's eyes. Nothing is recorded, stored or sent, and the page is not allowed to connect to any site but RelaRiC's own. Tracking stops when nobody has been in front of the screen for the set number of seconds, and the next visitor is asked again. With no camera, or if the visitor says no, a mouse or a finger moves the view instead. **Offer window mode** and the screen calibration (screen width and height, viewing distance, camera field of view) are in a model's Window mode settings, or in the institution's defaults.

A **3D kiosk** is a screen in a reading room or exhibition that plays a list of models and splats in turn. Staff who manage the institution set kiosks up under **3D kiosks**:

1. Give the kiosk a name and measure its screen. The values start from the institution's window-mode defaults.
2. Choose its idle attract loop (turn each object and move to the next, or keep turning the current one), the seconds for each object, and the seconds before tracking stops.
3. Add 3D models and Gaussian splats to its playlist and put them in order.
4. Open the kiosk address shown on its page, full screen, in the kiosk's browser.

A kiosk plays only published objects. An object that is withdrawn or made private leaves the kiosk at once. A kiosk that is not active has no page.

## Hotspots

A hotspot is a labelled point on the model: an annotation, a fact, a link, damage, or a detail worth a close look. On the model's page, click **Click on the model to choose the point**, click the point, give the title and a description in a language, and **Place the hotspot**. Open a hotspot to write it in another language, change its kind, colour or link, or delete it.

A hotspot's text is a draft until the record is published, and is withdrawn with it, as every value of a description is. A reader sees it in their language where it is written in it, else in the language it was first written in. In IIIF a hotspot is a Web Annotation at its point on the model; RiC-O has no term for it, so it is not in the RiC-O export.

## Turntable video

**Make a turntable video** on the model's page renders a video all round the model with Blender and keeps it as the model's access copy, for a page or a reader that cannot show a 3D model. It is made in the background.

## Sharing and IIIF

A published model can be embedded in another page from `/discover/models/{instantiation}/embed`, with its published hotspots. Add `?mode=float` or `?mode=scroll_in` to embed it floating or scrolling in, in a story or an article, whatever its own setting is. Its IIIF manifest is at `/iiif/3d/{instantiation}/manifest`, after the IIIF 3D group's release candidate of January 2026: the model, a camera and a light on a canvas with depth, and its hotspots as annotations at a point. That model is provisional until the IIIF 3D specification is final. Where the installation does not offer 3D models, the manifest's address is not found either.

## When something does not work

| Problem | What to try |
| --- | --- |
| The model does not load | Reload the page, or try another browser; a very large model can take a while |
| No viewing copy was made | Blender could not read the file; it is still kept, and can be downloaded |
| A hotspot is not shown to the public | Its text is a draft: publish the record |
| No augmented reality button | Turn it on in the model's settings; it needs an Android device with ARCore |

: When a 3D model does not work
