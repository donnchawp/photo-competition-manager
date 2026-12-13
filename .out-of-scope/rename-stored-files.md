# Renaming files uploaded before 0.7.0

Since 0.7.0 an entry's image, thumbnail and original are stored under random names. Files uploaded before that were named after the member and category (`jane-doe-colour-1.jpg`), and they keep those names.

The idea was for the database upgrade to rename them too, and to update the stored file names and the media library's records to match.

## Why this is out of scope

The name matters while a competition is being judged, because it says whose image it is. Most competitions uploaded before the change have already been judged, so there's nobody left to hide it from.

Renaming is also the riskiest kind of upgrade. It would move every photo a club has stored, along with each size WordPress made of it. If it stopped halfway, or a host refused a rename, entries would lose their images, and a club may have no other copy.

The part that did matter, anyone being able to list the originals, is fixed without touching a file: the upgrade makes existing originals private.

## Prior requests

- #309: Store entry images and originals under neutral file names; treat originals as admin-only media
