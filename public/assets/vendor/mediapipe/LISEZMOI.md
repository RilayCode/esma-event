# MediaPipe Tasks Vision (Google) — détection des points du visage dans le navigateur

Sert uniquement à la page « Me retrouver » : le maillage du visage et les consignes en direct
(« Position de la tête », « Regarde devant ») pendant le selfie. Rien ne quitte l'appareil :
le calcul se fait dans le navigateur, et la recherche elle-même reste faite par le moteur du serveur.

- `vision_bundle.js`, `wasm/vision_wasm_internal.js`, `wasm/vision_wasm_internal.wasm` :
  paquet npm `@mediapipe/tasks-vision` version 1.4.0 (fichier `vision_bundle.mjs` renommé en `.js`, commentaire de carte source retiré).
- `face_landmarker.task` : modèle « Face Landmarker » float16 v1, téléchargé depuis
  https://storage.googleapis.com/mediapipe-models/face_landmarker/face_landmarker/float16/1/face_landmarker.task
- Licence : Apache 2.0 (`LICENSE`, `NOTICE`). Libre et gratuit, usage commercial permis.

Poids : environ 18 Mo sur disque, 7,5 Mo une fois compressés par le serveur. Le navigateur ne les
télécharge qu'une fois, et seulement quand la caméra s'ouvre sur la page « Me retrouver ».
Pour mettre à jour : `npm pack @mediapipe/tasks-vision@<version>`, puis remplacer ces fichiers.
