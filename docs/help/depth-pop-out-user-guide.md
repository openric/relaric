---
title: Depth pop-out for photographs
category: AI assistance
order: 46
adapted_from: depth-pop-out-user-guide.md
---

# Depth pop-out for photographs

Most of an archive's photographs are flat: prints, negatives, glass plates, postcards, born-digital pictures. The Depth view gives them a little room. As a reader moves the mouse, or tilts a phone, the subject seems to stand out from its background. It is a computed visual effect, nothing more, and RelaRiC labels it **Computed effect** every time it appears.

The effect needs the photograph and a depth map: a greyscale picture of the same scene where light means near and dark means far. A depth map is made by a depth model through the institution's AI gateway, or uploaded by staff who made one elsewhere.

It is a Preview module, `depth`, off until an administrator turns it on (see Modules). Staff who may edit descriptions find **Depth pop-out** under **Manage** in the staff menu.

## Switching it on

Under **AI settings > Depth pop-out** there are three switches, all off at first except the review rule:

- **Offer the Depth view on record pages** turns on the Depth mode for images that have a depth map ready to show. Nothing changes for readers until a map exists.
- **Make depth maps through the AI gateway** lets RelaRiC send photographs to the gateway's depth model. It also needs AI on for the institution, with a gateway key. Leave it off and the Depth view still works with uploaded maps.
- **Show a depth map made by AI only once an archivist has accepted it** is on at first: a map from the model waits for review before readers see it.

The same fieldset sets the depth model, the licences a model may have, the transcript limit for leaving out text-heavy images, and the strength of the effect.

## Only in GPU hours

The gateway's GPUs are on from 06:00 to 18:00 South African time. Depth maps are made only then: the scheduled run `relaric:depth:make` works the queue every hour between 06:00 and 18:00, and a queue built at night waits for the morning. If the gateway does not answer, or does not offer depth yet, the run stops and every queued image stays queued.

## What is never sent

RelaRiC checks each image when it is queued and again just before the call, so a change made in between still counts. An image is never sent when:

- the record is under a community protocol, an embargo on its files or a security classification;
- its files wait for privacy screening;
- it has no JPEG, PNG or WebP copy under 25 MB.

Skipped images are counted with the reason, so a batch that comes back short says why.

## Documents are left out

A depth effect looks wrong on letters, maps, plans and printed pages, so these are left out unless an archivist includes them. An image counts as a document when its transcript is longer than the limit in the settings (200 characters at first), or when the record's resource type is text, a cartographic item, an architectural or technical drawing, or notated music. If the rule catches a real photograph, open its depth page and choose **Include it although it looks like a document**.

## Making depth maps

For **one image**, staff follow **Depth pop-out for this image** under the image, then **Queue it for a depth map**. For **all the images of a unit and the units below it**, use **Make depth maps for its photographs** on the unit's page. Each batch gets a reference. On the Depth pop-out page, **Make the queued depth maps now** runs the queue at once as a background job, in GPU hours only.

## Model, licence and receipt

Only a model whose licence allows commercial use is accepted. The default is Depth Anything V2 Small, under Apache-2.0; its larger versions carry a non-commercial licence and are refused. The gateway reports model, version and licence with each map; RelaRiC stores all three and refuses, without storing it, a map whose licence is not on the allowed list. Each call leaves a receipt in the chain of AI inferences, linked from the image's depth page. The map itself never goes into the log.

## Review

The depth page shows a live preview with the effect, and the model, version and licence. **Accept: show the Depth view** shows it to readers; **Switch the effect off** hides it for good, whatever else is set; **Back to waiting for review** hides it until someone decides. **Delete the depth map** removes the file and its record.

## Uploading a depth map

Upload a greyscale PNG or JPEG of the same shape as the photograph, up to 10 MB, on the image's depth page. RelaRiC saves it as a PNG. An uploaded map is shown straight away, because a person chose it, and can be switched off like any other.

## What readers see

Under an image with a map ready to show, two buttons offer **Image** and **Depth**. The Depth view follows the mouse, or touch on a phone; moves with the phone's tilt after **Move with tilt** (the phone asks first); and moves with the arrow keys once the picture has focus, with **Centre** to put it back. When a device asks for reduced motion, the picture stays still until the reader chooses **Allow motion**. A browser that cannot draw it shows the original image.

The depth map is served only to someone who may see the image's reference copy: on the public site, only for a published record and image, and never while it is under any of the restrictions above.
