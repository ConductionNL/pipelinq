# Design: kvk-set-staff-read-parties

The read group is the cast's `medewerkers` group (gid `kvk-medewerkers`), which every KvK staff account of the
cast is in. It is referenced by cast key, not by gid, so the set keeps working if the cast renames its groups.

The KCC group stays `crm_group` (full CRM rights). The read group gets read and export on client, contact,
ticket and partyIndicatorValue only, as register-access defines. Nothing KvK-specific is added to code.

The demo stack (ConductionNL/kvk-demo) runs the background job once in its seed, so the snapshot already holds
the applied access; on any other instance the five-minute job applies it.
