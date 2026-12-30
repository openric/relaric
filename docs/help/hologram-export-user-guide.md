---
title: Hologram export
category: Describing
order: 61
routes: models.holograms*
adapted_from: hologram-export-user-guide.md
---

# Hologram export

A hologram export makes an object seem to float in mid-air at an exhibition, a launch or a stand. RelaRiC renders a turntable of the 3D model on pure black and lays it out for the display you have. On every one of these displays black shows as nothing, so only the object is seen.

| Output | File | For |
| --- | --- | --- |
| Pepper's ghost video | MP4, 16:9, one view centred on black | A single sheet of glass or film at 45 degrees over a screen |
| Four-sided pyramid video | MP4, square, four views on black | A clear four-sided pyramid standing on a flat screen or tablet |
| LED fan video | MP4, square, one view centred on black | Spinning LED "hologram" fans |
| Light-field quilt image | PNG, a grid of views | Light-field displays that read quilt images |

: Hologram export outputs

Every video holds a whole number of turns, so the last frame leads straight back into the first and the loop has no jump.

The files have been checked by their properties only: format, size, frame rate and frame count. None has yet been tried on real Pepper's ghost, pyramid, LED fan or light-field hardware, so try a short export on your own display before you prepare a whole exhibition.

## Who can export

You need to be signed in, able to read the description, and able to receive the model file itself, by the same rules as downloading it: embargoes, community protocols, clearances and screening all apply. Exports are made from GLB models; a Gaussian splat cannot be exported.

An export is a copy, so for anyone who may not change the description, the record's rights must allow copies as well. Two things refuse it: a rights policy on the record that prohibits **reproduce**, and a rights grant in force on the instantiation or its record whose act is **Replicate** with the restriction **Not allowed**. Staff who may change the description are not held to these, as with rights policies everywhere in RelaRiC. The download checks again each time, so an export made before the rights changed cannot be downloaded afterwards by someone the new rights refuse.

Every export carries a credit line. It is the rights holder and the licence or rights statement, from the instantiation's rights first and then the record's. With neither, it is the record's title and repository. The credit line goes into the video's copyright and comment metadata, and you can show it on screen as part of the caption.

You see your own exports. Staff who may change the description see everyone's for that model.

## Making an export

1. On the description's page, under the 3D model, choose **Hologram export**.
2. Choose the **Display**.
3. For a video, choose the **Resolution** (the height; fans usually want a square of 512, 720, 1024 or 1080 pixels), the **Length** and the **Seconds for one turn**. A slow turn of 10 to 15 seconds usually looks best. Add a **Caption** if you want a line under the object, and tick **Show the credit line in the caption** to add the credit line to it. For the pyramid, leave **prepare the four views so the reflections read the right way round** on unless your pyramid shows the object mirrored.
4. For a light-field quilt, choose the **Quilt layout**.
5. Choose the **Lighting** (studio, soft or dramatic) and the **Camera height**, then **Make the export**.

The render runs in the background on the server's processor, never on a graphics card and never while you wait. Reload the page to see it change to **Ready**, with a Download link, or **Failed**, with the reason under Jobs. A short, small video takes a minute or two; a 60-second video at 1080 takes much longer. You can have two exports waiting or being made at once.

## Playing each output

**Pepper's ghost.** Lay the screen flat, face up, with the glass leaning away from the audience at 45 degrees above it. Turn the screen so the top of the picture is the edge furthest from the audience; the object then stands upright behind the glass. Play the MP4 full screen on loop with the player's controls hidden, and darken the room around it.

**Pyramid.** Lay the screen flat and stand the pyramid upside down in the middle of the picture, so each side sits over one of the four views. Walking around it shows the object from the front, the sides and the back, a quarter turn apart. The four views fill the outer thirds of the square and the middle stays black under the tip.

**LED fan.** Copy the MP4 to the fan as its maker describes, usually by memory card or phone app. Some fans convert the video in their own software, or need their own format; then open the MP4 in the maker's converter.

**Light-field quilt.** The quilt is one PNG holding all the views from left to right. Open it in the display's own viewer. The file name ends with the quilt settings, such as `_qs8x6a0.75`, which most players read. A moving quilt is not offered: it would mean dozens of renders for every frame.

## The quilt layout

A quilt is a plain image grid, an open layout, so no vendor software is needed to make one. The grid has columns x rows views, each tile at the display's own aspect ratio. View 0 is the leftmost camera and sits at the bottom left; the views run left to right along the bottom row, then row by row upwards. The cameras stand on a straight line, all facing the same way, spread evenly across the view cone, each with its lens shifted so the middle of the object stays on the display's focal plane.

| Layout | Grid | Quilt size | Aspect | View cone |
| --- | --- | --- | --- | --- |
| Portrait display | 8 x 6 (48 views) | 3360 x 3360 | 0.75 | 40 |
| Portrait display, quick preview | 8 x 6 | 1680 x 1680 | 0.75 | 40 |
| 16-inch landscape display | 7 x 7 (49 views) | 4096 x 4096 | 1.7778 | 40 |

: Light-field quilt layouts

Check these against the quilt settings your display's maker publishes. A display that is not listed is not supported until its layout is added; RelaRiC does not make a file that will not play.

## For administrators

The export kinds, lighting presets, resolutions and quilt layouts are vocabularies (`hologram-export-type`, `hologram-lighting`, `hologram-resolution`, `hologram-quilt-preset`). The limits are server settings: `RELARIC_HOLOGRAM_MAX_RESOLUTION` (1080), `RELARIC_HOLOGRAM_MAX_DURATION` (60 seconds), `RELARIC_HOLOGRAM_MAX_SECONDS_PER_TURN` (20), `RELARIC_HOLOGRAM_SAMPLES` (24), `RELARIC_HOLOGRAM_THREADS` (4) and `RELARIC_HOLOGRAM_MAX_ACTIVE_PER_USER` (2). Renders use Blender (Cycles on the processor) and FFmpeg under RelaRiC's process limits, on the files queue, so the files worker must be running. Finished files are kept in `RELARIC_HOLOGRAM_PATH` (by default `storage/app/hologram-exports`), outside the object store, because they are copies made for a screen and not part of the record. Deleting an export removes its file.
