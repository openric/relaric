# 30 December 2026 - security tests and relaric-2 CI failures

Plan objective 3 for 30 December 2026, on relaric-2.

## Which XML readers the security tests reach

Every reader that takes a document from outside parses it with `LIBXML_NONET` and without `LIBXML_NOENT` or `LIBXML_DTDLOAD`, so an entity is not expanded and no document type is loaded. The tests in `tests/Feature/AdversarialFilesTest.php` cover them as follows.

| Reader | Entities (file, address, parameter, billion laughs) | Document type (external file, address, public identifier, after a comment or PI, a second declaration) |
| --- | --- | --- |
| EAD 2002, with and without a namespace (`EadReader`) | yes | yes (540f8833) |
| EAD3 (`EadReader`) | through EAD 2002 | yes (540f8833) |
| EAC-CPF (`EacCpfReader`) | added 30 Dec | yes (540f8833) |
| EAC-F (`EacFReader`) | added 30 Dec | yes (540f8833) |
| Dublin Core import and its file check (#29) | added 30 Dec | added 30 Dec |
| Scan sidecar (`Intake::sidecar`) | added 30 Dec | added 30 Dec |
| File plan XML import | yes | not tested; same parse flags |
| Archivematica METS (`MetsParser`) | yes | not tested; same parse flags |
| OAI-PMH harvest and federation connectors | not tested; answers from a configured remote, same flags | not tested |

: XML readers and the security tests that reach them

The file check (`FileCheck`) swaps a file's own document type for the published DTD or schema before it validates; `ImportFileCheckHostileTest` covers the decoys.

## SAML and the SharePoint secret

`SamlSignOnTest` refused a signature by a key the metadata does not name, an answer changed after signing, an answer for another service provider, an answer to no request or one already answered, a key value in the message and an answer too large. Added on 30 December: an unsigned answer, an expired answer, and signature wrapping (an unsigned assertion naming someone else beside the signed one).

The SharePoint connection secret is stored encrypted and never shown back (`SharePointTransferTest`), and key rotation re-encrypts it (d585e892, after CI found it missing from the rotation list on 29 December).

## Causes of the relaric-2 CI failures

| Run (UTC) | Commit | Cause | Fixed by |
| --- | --- | --- | --- |
| 28 Dec 18:14 | 67ba0fa4 | `composer audit`: masterminds/html5 advisory GHSA-qx53-78cf-2vg2, published 15:22 UTC that day | masterminds/html5 2.14.0 on both lines |
| 29 Dec 14:27 | c962e8f5 | `EncryptedFieldsTest`: key rotation left out the SharePoint client secret | d585e892 |
| 30 Dec 07:05 | ebe23cc5 | `ChatbotAndComplianceTest` counted 11 AI services; #67 added one | d313c0b4 |
| 30 Dec 07:53 and 07:59 | d313c0b4, b02a0c21 | `SettingsAndScreensTest`: an editor saw an Admin menu, because #67 put Depth pop-out under Admin for anyone who may edit descriptions | Depth pop-out moved under Manage (30 Dec) |

: relaric-2 CI failures and their causes
