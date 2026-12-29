# three.js

Served by RelaRiC itself, so a 3D page makes no request to a third party. Loaded by an import map only on a page that needs it: the Gaussian splat viewer and the headset view (openric/relaric#70).

| File | Package and version | Licence |
| --- | --- | --- |
| `0.160.0/three.module.js` | `three` 0.160 | MIT |
| `0.160.0/addons/controls/OrbitControls.js`, `0.160.0/addons/loaders/OBJLoader.js`, `0.160.0/addons/loaders/STLLoader.js` | `three` 0.160 examples/jsm | MIT |
| `0.160.0/addons/loaders/GLTFLoader.js`, `0.160.0/addons/loaders/DRACOLoader.js`, `0.160.0/addons/utils/BufferGeometryUtils.js`, `0.160.0/addons/environments/RoomEnvironment.js` | `three` 0.160.1 examples/jsm (added for #70) | MIT |

The Draco decoder for the headset view is model-viewer's own copy in `public/vendor/model-viewer/draco`.
