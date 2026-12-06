<!--
SPDX-License-Identifier: EUPL-1.2
SPDX-FileCopyrightText: 2026 Conduction B.V.
-->

# Concept toegankelijkheidsverklaring

Dit is een concept dat uw organisatie aanvult en zelf publiceert.
De wet legt de toegankelijkheidsverklaring bij de organisatie die de dienst aanbiedt, niet bij de leverancier van de software.
Conduction vult hieronder in wat het [toegankelijkheidsrapport](accessibility-conformance-report.md) van pipelinq kan zeggen.
De velden tussen vierkante haken vult u zelf in.

## Hoe gebruikt u dit concept

1. Lees het [toegankelijkheidsrapport](accessibility-conformance-report.md) en het [auditverslag](wcag-audit-2026-11-30.md).
2. Vul de velden tussen vierkante haken in.
3. Kies de status die past bij uw eigen onderzoek (zie hieronder).
4. Publiceer de verklaring via het register van toegankelijkheidsverklaringen van de Rijksoverheid en zet de link op uw website.

## Verklaring

[Naam organisatie] streeft ernaar de werkomgeving voor medewerkers en de dienstverlening aan inwoners en ondernemers toegankelijk te maken, volgens de Europese norm EN 301 549 en de richtlijnen WCAG 2.1 op niveau AA.

Deze verklaring gaat over: [naam van de dienst, bijvoorbeeld "het klantcontactcentrum in pipelinq op https://[uw domein]/apps/pipelinq"].

### Status

[Kies de status die bij uw eigen onderzoek past: A, B, C, D of E.]

Wat pipelinq zelf kan zeggen: het onderzoek van 30 november 2026 vond vijf punten die niet aan WCAG 2.1 AA voldoen, en zestien criteria zijn nog niet onderzocht, waaronder de controle met een schermlezer.
Dat onderzoek is geen volledig onafhankelijk onderzoek van uw eigen installatie.
Status A of B past daarom pas na een eigen of aanvullend onderzoek.

### Onderzoek

| Onderdeel | Waarde |
|-----------|--------|
| Onderzoek door de leverancier | Conduction B.V., 30 november 2026, WCAG-EM, pipelinq 0.5.55 op Nextcloud 34.0.6 |
| Rapport | [Toegankelijkheidsrapport pipelinq](accessibility-conformance-report.md) |
| Eigen onderzoek | [Naam onderzoeker of bureau, datum, link naar het rapport, of "nog niet uitgevoerd"] |
| Onderzochte pagina's | Dashboard, werkplek klantcontact, mijn werk, wachtrij, vragen en meldingen, klanten, contactpersonen, leads, pijplijn en taken, met hun detailpagina's en de formulieren voor een klant en een melding |

### Bekende problemen

Deze punten voldoen nog niet aan WCAG 2.1 AA.
Bij elk punt staat waar het wordt opgelost.

| Criterium | Wat er misgaat | Oplossing |
|-----------|----------------|-----------|
| 1.4.3 Contrast | Een link naar gekoppelde gegevens op de pagina van een contactpersoon heeft te weinig contrast | [#4425](https://github.com/ConductionNL/pipelinq/issues/4425) |
| 1.4.10 Herschikken | Vijf pagina's schuiven opzij op een smal scherm; op de pagina van een contactpersoon valt de titel weg | [#4426](https://github.com/ConductionNL/pipelinq/issues/4426) |
| 2.4.2 Paginatitel | Alle pagina's hebben dezelfde titel in het browsertabblad | [#4429](https://github.com/ConductionNL/pipelinq/issues/4429) |
| 2.5.3 Label in naam | De leadscore en de totalen in de pijplijn noemen hun zichtbare tekst niet in hun naam | [#4427](https://github.com/ConductionNL/pipelinq/issues/4427) |
| 4.1.2 Naam, rol, waarde | Een klantveld op de werkplek heeft geen label; een menu op de klantpagina en de kaarten in de pijplijn worden verkeerd voorgelezen | [#4428](https://github.com/ConductionNL/pipelinq/issues/4428) |

[Voeg hier problemen toe die uw eigen onderzoek vond, en onderdelen van uw installatie die niet van pipelinq komen.]

Onderdelen van Nextcloud zelf, zoals de kopbalk en het app-menu, zijn geen onderdeel van pipelinq.
Hun toegankelijkheid hangt af van uw Nextcloud-versie: [Nextcloud-versie].

### Maatregelen en planning

- Conduction lost de bekende problemen op in volgende versies van pipelinq en herhaalt het onderzoek bij elke minor-release.
- [Beschrijf uw eigen maatregelen en wanneer u ze neemt.]
- [Datum waarop u de verklaring uiterlijk bijwerkt.]

## Contact

Loopt u tegen een probleem aan, of heeft u een vraag over de toegankelijkheid?
Neem dan contact op met [naam afdeling] via [e-mailadres] of [telefoonnummer].
U krijgt binnen [aantal] werkdagen antwoord.

Bent u niet tevreden met de oplossing?
Dan kunt u een klacht indienen via [klachtenprocedure], of terecht bij de Nationale ombudsman.

## Gegevens van de verklaring

| Veld | Waarde |
|------|--------|
| Organisatie | [Naam organisatie] |
| Datum van de verklaring | [Datum] |
| Laatste wijziging | [Datum] |
| Ondertekend door | [Naam en functie] |
