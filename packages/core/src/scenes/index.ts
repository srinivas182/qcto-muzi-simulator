/**
 * Scene catalogue (Sprint 6.1): the objects of each ready-made scene, how each starts, its label in the four
 * languages, and whether a learner can touch it. Small on purpose (it ships with the app shell); the 3D props
 * live with the 3D view (web/src/sim/scenes).
 *
 * The server keeps the same object lists in api/resources/scenes.json, checked by a test.
 */
export type SceneLocale = 'en' | 'zu' | 'xh' | 'af';
export interface SceneObject { start: string; label: Record<SceneLocale, string>; /** shown only, not touched (a screen, a status lamp) */ display?: boolean }
/** `detail_kb`: download for the Detailed look (0: shapes only, so the switch is hidden). */
/** `kit`: bench (3D, the default), desk (simulated desktop apps, Sprint 6.2), talk, or code (P2a coding workbench). */
export interface SceneInfo { id: string; title: string; programmes: string[]; kit?: 'bench' | 'desk' | 'talk' | 'code' | 'git' | 'logs' | 'biz' | 'cli' | 'build' | 'win' | 'shift' | 'safety'; detail_kb?: number; objects: Record<string, SceneObject> }

const o = (start: string, en: string, zu: string, xh: string, af: string, display = false): SceneObject => ({ start, label: { en, zu, xh, af }, ...(display ? { display } : {}) });

export const SCENE_INFO: Record<string, SceneInfo> = {
  'pc-bench': { id: 'pc-bench', title: 'PC repair bench', programmes: ['technical-support', 'laptop-pc-repair'], detail_kb: 2495, objects: {
    'pc-power': o('idle', 'PC power button', 'Inkinobho yokuvula i-PC', 'Iqhosha lokuvula i-PC', 'Rekenaar se aan-knoppie'),
    'wall-switch': o('on', 'Wall socket switch', 'Iswishi yesokhethi lodonga', 'Iswitshi yesokethi eludongeni', 'Muurprop-skakelaar'),
    strap: o('off', 'Antistatic wrist strap', 'Ibhande lesihlakala elivimbela ugesi omile', 'Ibhanti lesihlahla elithintela umbane ongashukumiyo', 'Antistatiese polsband'),
    'case-panel': o('closed', 'Side panel of the case', 'Uhlangothi lwekhesi', 'Icala lekhesi', 'Sypaneel van die kas'),
    'ram-old': o('in', 'Faulty RAM stick', 'I-RAM enephutha', 'I-RAM enempazamo', 'Foutiewe RAM-stokkie'),
    'ram-new': o('bench', 'New RAM stick', 'I-RAM entsha', 'I-RAM entsha', 'Nuwe RAM-stokkie'),
    'slot-a1': o('full', 'Memory slot A1', 'Isikhala sememori A1', 'Indawo yememori A1', 'Geheuegleuf A1'),
    monitor: o('off', 'Monitor', 'Isikrini', 'Isikrini', 'Monitor'), // touchable since C3b: TS-S28 starts the stress test on it
    screwdriver: o('bench', 'Screwdriver', 'Isikulufo', 'Isikrufu', 'Skroewedraaier'),
    'psu-cable': o('in', 'Power cable at the back', 'Ikhebuli lamandla ngemuva', 'Intambo yombane ngasemva', 'Kragkabel agter'),
    // C3b: parts for the power supply and upgrade jobs. The spares start as 'none' (not on the bench); a job brings them
    // out with its variant's start states, so the earlier jobs on this bench look exactly as before.
    psu: o('in', 'Power supply in the case (400 W)', 'Ugesi ophakela ekhesini (400 W)', 'Isixhobo sombane ekhesini (400 W)', 'Kragbron in die kas (400 W)'),
    'psu-bay': o('full', 'Power supply bay', 'Indawo yokuhlala kwe-power supply', 'Indawo yesixhobo sombane', 'Kragbron-vak'),
    'psu-new': o('none', 'Known-good power supply (650 W)', 'Ugesi ophakela owaziwa ukuthi uyasebenza (650 W)', 'Isixhobo sombane esaziwa ukuba siyasebenza (650 W)', 'Bekende goeie kragbron (650 W)'),
    gpu: o('in', 'Graphics card', 'Ikhadi lezithombe', 'Ikhadi lemifanekiso', 'Grafiese kaart'),
    'pcie-x16': o('full', 'PCIe x16 slot', 'Isikhala se-PCIe x16', 'Isithuba se-PCIe x16', 'PCIe x16-gleuf'),
    'gpu-new': o('none', 'New graphics card', 'Ikhadi lezithombe elisha', 'Ikhadi lemifanekiso elitsha', 'Nuwe grafiese kaart'),
    'gpu-power': o('in', 'Graphics card power lead (8-pin)', 'Ikhebuli lamandla lekhadi lezithombe (8-pin)', 'Intambo yombane yekhadi lemifanekiso (8-pin)', 'Grafiese kaart se kragkabel (8-pen)'),
    'drive-bay': o('full', 'Drive cage', 'Ikheji yama-drive', 'Ikheyiji yee-drive', 'Aandrywerhok'),
    'ssd-new': o('none', 'New SSD (2.5-inch)', 'I-SSD entsha (2.5-intshi)', 'I-SSD entsha (2.5-intshi)', 'Nuwe SSD (2,5-duim)'),
    'sata-cable': o('none', 'SATA data and power cables', 'Amakhebuli e-SATA edatha namandla', 'Iintambo ze-SATA zedatha nezombane', 'SATA-data- en kragkabels'),
  } },
  // C4: an office desk with the router, switch, a network wall point and the new printer (Technical Support).
  'net-corner': { id: 'net-corner', title: 'Office network corner', programmes: ['technical-support'], detail_kb: 929, objects: {
    'wall-switch': o('on', 'Wall socket switch', 'Iswishi yesokhethi lodonga', 'Iswitshi yesokethi eludongeni', 'Muurprop-skakelaar'),
    laptop: o('desktop', 'IT laptop', 'I-laptop ye-IT', 'I-laptop ye-IT', 'IT-skootrekenaar'),
    router: o('off', 'Office router', 'I-router yehhovisi', 'I-router yeofisi', 'Kantoorroeteerder'),
    'wall-port': o('live', 'Wall network port D14-A', 'Isikhala senethiwekhi eludongeni D14-A', 'Isithuba sothungelwano eludongeni D14-A', 'Muurnetwerkpoort D14-A'),
    'wall-port-b': o('live', 'Wall network port D14-B', 'Isikhala senethiwekhi eludongeni D14-B', 'Isithuba sothungelwano eludongeni D14-B', 'Muurnetwerkpoort D14-B'),
    'patch-cable': o('bench', 'Blue patch cable', 'Ikhebuli eliluhlaza lokuxhuma', 'Intambo eluhlaza yokudibanisa', 'Blou koppelkabel'),
    tester: o('bench', 'Cable tester', 'Isihloli sekhebuli', 'Isixhobo sokuvavanya iintambo', 'Kabeltoetser'),
    'cable-new': o('none', 'New network cable (Cat6)', 'Ikhebuli lenethiwekhi elisha (Cat6)', 'Intambo yothungelwano entsha (Cat6)', 'Nuwe netwerkkabel (Cat6)'),
    crimper: o('none', 'RJ45 crimping tool', 'Ithuluzi lokucindezela i-RJ45', 'Isixhobo sokucinezela i-RJ45', 'RJ45-krimptang'),
    printer: o('off', 'Printer display', 'Isibonisi sephrinta', 'Umboniso weprinta', 'Drukkerskerm', true),
    'printer-power': o('off', 'Printer power button', 'Inkinobho yamandla yephrinta', 'Iqhosha lombane leprinta', 'Drukker se aan-knoppie'),
  } },
  'laptop-bench': { id: 'laptop-bench', title: 'Laptop repair bench', programmes: ['laptop-pc-repair', 'technical-support'], detail_kb: 542, objects: {
    'wall-switch': o('on', 'Wall socket switch', 'Iswishi yesokhethi lodonga', 'Iswitshi yesokethi eludongeni', 'Muurprop-skakelaar'),
    charger: o('in', 'Laptop charger', 'Ishaja ye-laptop', 'Itshaja ye-laptop', 'Skootrekenaarlaaier'),
    strap: o('off', 'Antistatic wrist strap', 'Ibhande lesihlakala elivimbela ugesi omile', 'Ibhanti lesihlahla elithintela umbane ongashukumiyo', 'Antistatiese polsband'),
    'laptop-lid': o('open', 'Laptop lid', 'Isivalo se-laptop', 'Isiciko se-laptop', 'Skootrekenaardeksel'),
    'laptop-power': o('off', 'Laptop power button', 'Inkinobho yamandla ye-laptop', 'Iqhosha lombane le-laptop', 'Skootrekenaar-kragknoppie'),
    'bottom-panel': o('closed', 'Bottom cover', 'Isembozo esingezansi', 'Isigqubuthelo esingezantsi', 'Onderste deksel'),
    battery: o('connected', 'Internal battery connector', 'Isixhumi sebhethri sangaphakathi', 'Isidibanisi sebhetri sangaphakathi', 'Interne batteryverbinding'),
    'ram-b': o('in', 'Memory slot B', 'Isikhala sememori B', 'Indawo yememori B', 'Geheuegleuf B'),
    'ram-new': o('none', 'New 8 GB memory stick (SO-DIMM)', 'Induku yememori entsha ye-8 GB (SO-DIMM)', 'Intonga yememori entsha ye-8 GB (SO-DIMM)', 'Nuwe 8 GB-geheuestokkie (SO-DIMM)'),
    'ssd-old': o('in', 'Failing SSD', 'I-SSD ehlulekayo', 'I-SSD esilelayo', 'Foutiewe SSD'),
    'ssd-new': o('bench', 'New SSD', 'I-SSD entsha', 'I-SSD entsha', 'Nuwe SSD'),
    'm2-slot': o('full', 'M.2 slot', 'Isikhala se-M.2', 'Isithuba se-M.2', 'M.2-gleuf'),
    screwdriver: o('bench', 'Precision screwdriver', 'Isikulufo esincane', 'Isikrufu esincinci', 'Presisie-skroewedraaier'),
    multimeter: o('off', 'Multimeter (range knob)', 'I-multimeter (inkinobho yebanga)', 'I-multimeter (iqhosha loluhlu)', 'Multimeter (bereikknop)'),
    'meter-lcd': o('off', 'Multimeter reading', 'Ukufunda kwe-multimeter', 'Ukufundwa kwe-multimeter', 'Multimeterlesing', true),
    'probe-red': o('bench', 'Red probe (+)', 'Iphrobhu ebomvu (+)', 'Iprobhu ebomvu (+)', 'Rooi toetspen (+)'),
    'probe-black': o('bench', 'Black probe (COM)', 'Iphrobhu emnyama (COM)', 'Iprobhu emnyama (COM)', 'Swart toetspen (COM)'),
    'tp-dc': o('free', 'Charger plug centre pin (+)', 'Iphini elimaphakathi leplaki yeshaja (+)', 'Isikhonkwane esisembindini seplagi yetshaja (+)', 'Laaierprop se middelpen (+)'),
    'tp-dcgnd': o('free', 'Charger plug outer barrel (−)', 'Ingxenye yangaphandle yeplaki yeshaja (−)', 'Icala langaphandle leplagi yetshaja (−)', 'Laaierprop se buitekant (−)'),
    'battery-pack': o('in', 'Battery pack', 'Iphakethe lebhethri', 'Ipakethi yebhetri', 'Batterypak'),
    'battery-new': o('bench', 'New battery pack', 'Iphakethe lebhethri elisha', 'Ipakethi yebhetri entsha', 'Nuwe batterypak'),
    screen: o('off', 'Laptop screen', 'Isikrini se-laptop', 'Isikrini se-laptop', 'Skootrekenaarskerm', true),
    temp: o('hot', 'Temperature on screen', 'Izinga lokushisa esikrinini', 'Iqondo lobushushu esikrinini', 'Temperatuur op skerm', true),
    fan: o('dusty', 'Cooling fan', 'Ifeni yokupholisa', 'Ifeni yokupholisa', 'Koelwaaier'),
    'fan-new': o('bench', 'New fan', 'Ifeni entsha', 'Ifeni entsha', 'Nuwe waaier'),
    heatsink: o('on', 'Copper heat pipe', 'Ipayipi lethusi lokushisa', 'Umbhobho wobhedu wobushushu', 'Koperhittepyp'),
    paste: o('old', 'Thermal paste on the processor', 'I-thermal paste ku-processor', 'I-thermal paste kwi-processor', 'Termiese pasta op die verwerker'),
    'air-can': o('bench', 'Compressed air', 'Umoya ocindezelwe', 'Umoya oxinzelelweyo', 'Saamgeperste lug'),
    iso: o('bench', 'Isopropyl alcohol and cloth', 'Utshwala be-isopropyl nendwangu', 'Utywala be-isopropyl nelaphu', 'Isopropielalkohol en lap'),
    'paste-tube': o('bench', 'New thermal paste', 'I-thermal paste entsha', 'I-thermal paste entsha', 'Nuwe termiese pasta'),
    backup: o('bench', 'Backup drive', 'Idrayivu yokugcina', 'Idrayivu yogcino', 'Rugsteunskyf'),
  } },
  'phone-bench': { id: 'phone-bench', title: 'Cellphone repair bench', programmes: ['cellphone-repair'], detail_kb: 44, objects: {
    'phone-power': o('on', 'Phone power button', 'Inkinobho yamandla yefoni', 'Iqhosha lombane lefowuni', 'Foon-kragknoppie'),
    strap: o('off', 'Antistatic wrist strap', 'Ibhande lesihlakala elivimbela ugesi omile', 'Ibhanti lesihlahla elithintela umbane ongashukumiyo', 'Antistatiese polsband'),
    'heat-pad': o('off', 'Heat pad', 'Iphedi yokushisa', 'Iphedi yobushushu', 'Hittepad'),
    'suction-cup': o('bench', 'Suction cup', 'Inkomishi yokumunca', 'Ikomityi yokutsala', 'Suigkoppie'),
    spudger: o('bench', 'Plastic spudger', 'Ithuluzi lepulasitiki lokuvula', 'Isixhobo seplastiki sokuvula', 'Plastiese wigstok'),
    tweezers: o('bench', 'Metal tweezers', 'Isincishi sensimbi', 'Isincinci sesinyithi', 'Metaalpinset'),
    iso: o('bench', 'Isopropyl alcohol', 'Utshwala be-isopropyl', 'Utywala be-isopropyl', 'Isopropielalkohol'),
    'screen-old': o('in', 'Cracked screen', 'Isikrini esiqhekekile', 'Isikrini esiqhekekileyo', 'Gekraakte skerm'),
    'screen-new': o('bench', 'New screen', 'Isikrini esisha', 'Isikrini esitsha', 'Nuwe skerm'),
    shield: o('on', 'Connector shield', 'Isivikelo sezixhumi', 'Ikhuselo lezidibanisi', 'Verbindingsplaat'),
    'screw-short': o('in', 'Short screw', 'Isikulufo esifushane', 'Isikrufu esifutshane', 'Kort skroef'),
    'screw-long': o('in', 'Long screw', 'Isikulufo eside', 'Isikrufu eside', 'Lang skroef'),
    'hole-board': o('full', 'Screw hole over the board', 'Imbobo yesikulufo phezu kwebhodi', 'Umngxuma wesikrufu ngaphezu kwebhodi', 'Skroefgat oor die bord'),
    'hole-frame': o('full', 'Screw hole in the frame', 'Imbobo yesikulufo ohlakeni', 'Umngxuma wesikrufu kwisakhelo', 'Skroefgat in die raam'),
    'battery-plug': o('connected', 'Battery connector', 'Isixhumi sebhethri', 'Isidibanisi sebhetri', 'Batteryverbinding'),
    'flex-display': o('connected', 'Display connector', 'Isixhumi sesibonisi', 'Isidibanisi somboniso', 'Skermverbinding'),
    battery: o('in', 'Battery', 'Ibhethri', 'Ibhetri', 'Battery'),
    'battery-tabs': o('in', 'Battery pull tabs', 'Amathebhu okudonsa ibhethri', 'Iithebhu zokutsala ibhetri', 'Battery-trekstrokies'),
    'fire-bin': o('empty', 'Fire-safe battery bin', 'Umgqomo webhethri ophephile emlilweni', 'Umgqomo webhetri okhuselekileyo emlilweni', 'Brandveilige batterydrom'),
    'usb-meter': o('bench', 'USB power meter', 'Imitha yamandla ye-USB', 'Imitha yombane ye-USB', 'USB-kragmeter'),
    tray: o('empty', 'Screw mat', 'Umata wezikulufo', 'Umthi wezikrufu', 'Skroefmat'),
    display: o('cracked', 'Phone display', 'Isibonisi sefoni', 'Umboniso wefowuni', 'Foonskerm', true),
    board: o('ok', 'Phone board', 'Ibhodi yefoni', 'Ibhodi yefowuni', 'Foonbord', true),
    'meter-reading': o('off', 'Meter reading', 'Ukufunda kwemitha', 'Ukufundwa kwemitha', 'Meterlesing', true),
    // R1: the digital multimeter, its probes and the points you measure on.
    multimeter: o('off', 'Multimeter (range knob)', 'I-multimeter (inkinobho yebanga)', 'I-multimeter (iqhosha loluhlu)', 'Multimeter (bereikknop)'),
    'meter-lcd': o('off', 'Multimeter reading', 'Ukufunda kwe-multimeter', 'Ukufundwa kwe-multimeter', 'Multimeterlesing', true),
    'probe-red': o('bench', 'Red probe (+)', 'Iphrobhu ebomvu (+)', 'Iprobhu ebomvu (+)', 'Rooi toetspen (+)'),
    'probe-black': o('bench', 'Black probe (COM)', 'Iphrobhu emnyama (COM)', 'Iprobhu emnyama (COM)', 'Swart toetspen (COM)'),
    screwdriver: o('bench', 'Precision Phillips screwdriver', 'Isikulufo esincane sePhillips', 'Isikrufu esincinci sePhillips', 'Presisie-Phillips-skroewedraaier'),
    'battery-new': o('bench', 'New battery', 'Ibhethri entsha', 'Ibhetri entsha', 'Nuwe battery'),
    'tp-vbat': o('free', 'Battery + pad (VBAT)', 'Iphedi + yebhethri (VBAT)', 'Iphedi + yebhetri (VBAT)', 'Battery + kontak (VBAT)'),
    'tp-gnd': o('free', 'Battery − pad (GND)', 'Iphedi − yebhethri (GND)', 'Iphedi − yebhetri (GND)', 'Battery − kontak (GND)'),
  } },
  'server-room': { id: 'server-room', title: 'Server room', programmes: ['systems-support'], detail_kb: 1036, objects: {
    change: o('pending', 'Change request', 'Isicelo soshintsho', 'Isicelo senguqu', 'Veranderingsversoek'),
    console: o('closed', 'RAID manager on the laptop', 'Isiphathi se-RAID ku-laptop', 'Umlawuli we-RAID kwi-laptop', 'RAID-bestuurder op die skootrekenaar'),
    raid: o('degraded', 'RAID status', 'Isimo se-RAID', 'Imeko ye-RAID', 'RAID-status', true),
    locate: o('off', 'Locate light button', 'Inkinobho yesibani sokuthola', 'Iqhosha lesibane sokufumana', 'Opspoorligknoppie'),
    strap: o('off', 'Antistatic wrist strap', 'Ibhande lesihlakala elivimbela ugesi omile', 'Ibhanti lesihlahla elithintela umbane ongashukumiyo', 'Antistatiese polsband'),
    'rack-door': o('closed', 'Rack door', 'Umnyango we-rack', 'Ucango lwe-rack', 'Rakdeur'),
    'disk-2': o('in', 'Disk in bay 2', 'Idiski esikhaleni 2', 'Idiski kwindawo 2', 'Skyf in gleuf 2'),
    'disk-failed': o('in', 'Disk in bay 3 (amber light)', 'Idiski esikhaleni 3 (isibani esiwolintshi)', 'Idiski kwindawo 3 (isibane esiorenji)', 'Skyf in gleuf 3 (amber lig)'),
    'bay-3': o('full', 'Bay 3', 'Isikhala 3', 'Indawo 3', 'Gleuf 3'),
    'disk-new': o('bench', 'New disk', 'Idiski entsha', 'Idiski entsha', 'Nuwe skyf'),
    asset: o('open', 'Asset register', 'Irejista yempahla', 'Irejista yeempahla', 'Bateregister'),
    ups: o('online', 'UPS', 'I-UPS', 'I-UPS', 'UPS', true),
    tester: o('bench', 'Cable tester', 'Isihloli sekhebuli', 'Isixhobo sokuvavanya intambo', 'Kabeltoetser'),
    'port-14': o('empty', 'Patch panel port 14', 'Imbobo 14 yephaneli', 'Isiphumo 14 sephaneli', 'Paneelpoort 14'),
    'patch-cable': o('bench', 'Patch cable', 'Ikhebuli lokuxhuma', 'Intambo yokudibanisa', 'Laskabel'),
    'switch-port': o('down', 'Switch port light', 'Isibani sembobo ye-switch', 'Isibane sesiphumo se-switch', 'Skakelaarpoortlig', true),
    label: o('bench', 'Cable label', 'Ilebula lekhebuli', 'Ilebhile yentambo', 'Kabeletiket'),
  } },
  'robot-cell': { id: 'robot-cell', title: 'Robot cell', programmes: ['robotics'], objects: {
    estop: o('released', 'Emergency stop', 'Isimiso esiphuthumayo', 'Ukumisa okungxamisekileyo', 'Noodstop'),
    isolator: o('on', 'Main isolator', 'Isihlukanisi esikhulu', 'Isahluli esikhulu', 'Hoofisoleerder'),
    padlock: o('bench', 'Personal lock-out padlock', 'Ingidi yomuntu yokukhiya', 'Iqhagi lomntu lokutshixa', 'Persoonlike uitsluitslot'),
    tag: o('bench', 'Danger tag', 'Ithegi yengozi', 'Ithegi yengozi', 'Gevaarkaartjie'),
    'guard-door': o('closed', 'Guard door', 'Umnyango wokuvikela', 'Ucango lokhuselo', 'Skermdeur'),
    pendant: o('auto', 'Teach pendant', 'I-teach pendant', 'I-teach pendant', 'Leerhanger'),
    arm: o('running', 'Robot arm', 'Ingalo yerobhothi', 'Ingalo yerobhothi', 'Robotarm'),
    gripper: o('worn', 'Gripper fingers', 'Iminwe yokubamba', 'Iminwe yokubamba', 'Gryperveers'),
    'gripper-new': o('bench', 'New gripper fingers', 'Iminwe emisha yokubamba', 'Iminwe emitsha yokubamba', 'Nuwe gryperveers'),
    tester: o('bench', 'Voltage tester', 'Isihloli sikagesi', 'Isivavanyi sombane', 'Spanningstoetser'),
    lamp: o('green', 'Status lamp', 'Isibani sesimo', 'Isibane semeko', 'Statuslamp', true),
    sensor: o('ok', 'Part sensor', 'Inzwa yezingxenye', 'Isivamvo sezixhobo', 'Onderdeelsensor'),
    logbook: o('open', 'Fault and repair log', 'Incwadi yamaphutha nokulungisa', 'Incwadi yeempazamo nokulungisa', 'Fout- en herstellogboek'),
    ppe: o('bench', 'Safety glasses', 'Izibuko zokuphepha', 'Iiglasi zokhuseleko', 'Veiligheidsbril'),
  } },
  'drone-bench': { id: 'drone-bench', title: 'Drone workshop', programmes: ['drone-piloting-repairs'], objects: {
    'drone-power': o('off', 'Drone power button', 'Inkinobho yamandla ye-drone', 'Iqhosha lombane le-drone', 'Hommeltuig-kragknoppie'),
    battery: o('in', 'Flight battery (LiPo)', 'Ibhethri yokundiza (LiPo)', 'Ibhetri yokubhabha (LiPo)', 'Vlugbattery (LiPo)'),
    'lipo-bag': o('empty', 'Fire-safe LiPo bag', 'Isikhwama se-LiPo esivikela umlilo', 'Ingxowa ye-LiPo ekhusela umlilo', 'Brandveilige LiPo-sak'),
    'prop-damaged': o('on', 'Chipped propeller', 'Uphephela olulimele', 'Ipropela eyonakeleyo', 'Geskilferde skroef'),
    'prop-new': o('bench', 'New propeller', 'Uphephela olusha', 'Ipropela entsha', 'Nuwe skroef'),
    'motor-mount': o('empty', 'Motor shaft', 'Isiqu senjini', 'Isiqu senjini', 'Motoras'),
    controller: o('off', 'Remote controller', 'Isilawuli kude', 'Isilawuli kude', 'Afstandbeheerder'),
    'gimbal-clamp': o('on', 'Gimbal clamp', 'Isibambo se-gimbal', 'Isibambo se-gimbal', 'Gimbal-klamp'),
    checklist: o('open', 'Pre-flight checklist', 'Uhlu lokuhlola ngaphambi kokundiza', 'Uluhlu lokujonga phambi kokubhabha', 'Voorvlug-kontrolelys'),
    screwdriver: o('bench', 'Hex driver', 'Isikulufo se-hex', 'Isikrufu se-hex', 'Seskantsleutel'),
    status: o('off', 'Drone status light', 'Isibani sesimo se-drone', 'Isibane semeko se-drone', 'Hommeltuig-statuslig', true),
    cells: o('ok', 'Battery cells', 'Amaseli ebhethri', 'Iiseli zebhetri', 'Batteryselle', true),
    'battery-new': o('bench', 'Spare flight battery', 'Ibhethri lokundiza elisele', 'Ibhetri yokubhabha eyongezelelweyo', 'Spaar-vlugbattery'),
    bay: o('full', 'Battery bay', 'Indawo yebhethri', 'Indawo yebhetri', 'Batteryvak'),
    map: o('closed', 'Airspace map on the tablet', 'Imephu yomkhathi kuthebhulethi', 'Imaphu yesibhakabhaka kwithebhulethi', 'Lugruimkaart op die tablet'),
    wind: o('bench', 'Wind meter', 'Isikali somoya', 'Isixhobo somoya', 'Windmeter'),
    logbook: o('open', 'Flight log', 'Ilogi yokundiza', 'Ilogi yokubhabha', 'Vluglogboek'),
  } },
  // Desktop kit (Sprint 6.2): simulated workplace software. Objects are the buttons, rows and fields a learner uses.
  'office-desk': { id: 'office-desk', title: 'Office desktop (mail, spreadsheet, files)', kit: 'desk', programmes: ['end-user-computing-intermediate', 'end-user-computing-advanced'], objects: {
    'mail-boss': o('unread', 'Email from the manager', 'I-imeyili evela kumphathi', 'I-imeyile evela kumphathi', 'E-pos van die bestuurder'),
    'mail-phish': o('unread', 'Suspicious email', 'I-imeyili esolisayo', 'I-imeyile ekrokrisayo', 'Verdagte e-pos'),
    'mail-invoice': o('unread', 'Email with an invoice', 'I-imeyili ene-invoyisi', 'I-imeyile ene-invoyisi', 'E-pos met ’n faktuur'),
    'mail-report': o('ready', 'Report phishing', 'Bika ubugebengu bokweba imininingwane', 'Xela ubuqhetseba', 'Rapporteer uitvissing'),
    'mail-reply': o('ready', 'Reply', 'Phendula', 'Phendula', 'Antwoord'),
    'mail-body': o('empty', 'Reply text', 'Umbhalo wempendulo', 'Umbhalo wempendulo', 'Antwoordteks'),
    'cell-b6': o('empty', 'Spreadsheet cell B6 (total)', 'Iseli B6 (isamba)', 'Iseli B6 (itotali)', 'Sel B6 (totaal)'),
    'sheet-save': o('ready', 'Save the spreadsheet', 'Gcina i-spreadsheet', 'Gcina i-spreadsheet', 'Stoor die sigblad'),
    'share-internal': o('ready', 'Share with colleagues only', 'Yabelana nozakwethu kuphela', 'Yabelana noogxa kuphela', 'Deel net met kollegas'),
    'share-public': o('ready', 'Share with anyone with the link', 'Yabelana nanoma ubani onesixhumanisi', 'Yabelana nabani na onekhonkco', 'Deel met enigiemand met die skakel'),
  } },
  'helpdesk-desk': { id: 'helpdesk-desk', title: 'Service desk (tickets, terminal, directory)', kit: 'desk', programmes: ['technical-support', 'systems-support'], objects: {
    'ticket-101': o('new', 'Ticket 101: cannot print', 'Ithikithi 101: akakwazi ukuphrinta', 'Itikiti 101: akakwazi ukuprinta', 'Kaartjie 101: kan nie druk nie'),
    'ticket-102': o('new', 'Ticket 102: VPN down for a branch', 'Ithikithi 102: i-VPN ayisebenzi egatsheni', 'Itikiti 102: i-VPN ayisebenzi kwisebe', 'Kaartjie 102: VPN af vir ’n tak'),
    'prio-high': o('ready', 'Set priority: high', 'Beka ukubaluleka: okuphezulu', 'Misela ukubaluleka: okuphezulu', 'Stel prioriteit: hoog'),
    'prio-low': o('ready', 'Set priority: low', 'Beka ukubaluleka: okuphansi', 'Misela ukubaluleka: okuphantsi', 'Stel prioriteit: laag'),
    'ticket-note': o('empty', 'Ticket work note', 'Inothi lomsebenzi lethikithi', 'Inqaku lomsebenzi letikiti', 'Werknota op die kaartjie'),
    'ticket-escalate': o('ready', 'Escalate to network team', 'Dlulisela eqenjini lenethiwekhi', 'Dlulisela kwiqela lenethiwekhi', 'Eskaleer na netwerkspan'),
    'ticket-resolve': o('ready', 'Resolve ticket', 'Xazulula ithikithi', 'Sombulula itikiti', 'Los kaartjie op'),
    term: o('ready', 'Command prompt', 'Umyalo', 'Umyalelo', 'Opdragprompt'),
    'user-unlock': o('locked', 'Unlock user account', 'Vula i-akhawunti yomsebenzisi', 'Vula iakhawunti yomsebenzisi', 'Ontsluit gebruikersrekening'),
    'user-reset': o('ready', 'Reset user password', 'Setha kabusha iphasiwedi', 'Seta kwakhona igama lokugqitha', 'Herstel gebruikerswagwoord'),
    // C5b: multi-factor recovery (hidden unless a job opens the case) and the knowledge base.
    'mfa-case': o('none', 'Multi-factor case', 'Icala lokungena ngezinyathelo eziningi', 'Ityala lokungena ngamanyathelo amaninzi', 'Multifaktor-saak', true),
    'mfa-verify': o('ready', 'Call back on the HR record number', 'Shayela emuva enombolweni ye-HR', 'Tsalela umva kwinombolo ye-HR', 'Bel terug op die HR-nommer'),
    'mfa-remove': o('ready', 'Remove old authenticator', 'Susa i-authenticator endala', 'Susa i-authenticator endala', 'Verwyder ou verifieerder'),
    'mfa-enrol': o('ready', 'Send enrolment link', 'Thumela isixhumanisi sokubhalisa', 'Thumela ikhonkco lokubhalisa', 'Stuur inskrywingskakel'),
    'sec-report': o('ready', 'Report to security lead', 'Bika kumholi wezokuphepha', 'Xela kwinkokeli yezokhuseleko', 'Rapporteer aan sekuriteitshoof'),
    'kb-draft': o('none', 'Knowledge article draft', 'Uhlaka lwe-athikili yolwazi', 'Uyilo lwenqaku lolwazi', 'Kennisartikel-konsep', true),
    'kb-new': o('ready', 'New knowledge article', 'I-athikili yolwazi entsha', 'Inqaku lolwazi elitsha', 'Nuwe kennisartikel'),
    'kb-publish': o('ready', 'Send article for review', 'Thumela i-athikili ukuze ibuyekezwe', 'Thumela inqaku ukuze lihlolwe', 'Stuur artikel vir hersiening'),
  } },
  'soc-desk': { id: 'soc-desk', title: 'Security operations desk (alerts, response, notes)', kit: 'desk', programmes: ['cybersecurity-defender'], objects: {
    'alert-bruteforce': o('new', 'Alert: many failed sign-ins', 'Isexwayiso: ukungena okuningi okuhlulekile', 'Isilumkiso: ukungena okuninzi okungaphumelelanga', 'Waarskuwing: baie mislukte aanmeldings'),
    'alert-fp': o('new', 'Alert: scheduled backup task', 'Isexwayiso: umsebenzi wokulondoloza ohleliwe', 'Isilumkiso: umsebenzi wogcino ocwangcisiweyo', 'Waarskuwing: geskeduleerde rugsteuntaak'),
    'alert-malware': o('new', 'Alert: files being encrypted', 'Isexwayiso: amafayela ayabethelwa', 'Isilumkiso: iifayile ziyabethelwa', 'Waarskuwing: lêers word geïnkripteer'),
    'host-isolate': o('ready', 'Isolate the computer', 'Hlukanisa ikhompyutha', 'Yahlula ikhompyutha', 'Isoleer die rekenaar'),
    'ip-block': o('ready', 'Block the source address', 'Vimba ikheli lomthombo', 'Vala idilesi yomthombo', 'Blokkeer die bronadres'),
    'alert-close': o('ready', 'Close as false positive', 'Vala njengesexwayiso esingesilo', 'Vala njengesilumkiso esingeyiso', 'Sluit as vals positief'),
    'alert-escalate': o('ready', 'Escalate to incident response', 'Dlulisela ekuphenduleni izehlakalo', 'Dlulisela ekuphenduleni iziganeko', 'Eskaleer na insidentreaksie'),
    'incident-note': o('empty', 'Incident note', 'Inothi lesehlakalo', 'Inqaku lesiganeko', 'Insidentnota'),
    term: o('ready', 'Investigation console', 'Ikhonsoli yophenyo', 'Ikhonsoli yophando', 'Ondersoekkonsole'),
  } },
  'agent-desk': { id: 'agent-desk', title: 'Contact centre desk (CRM, knowledge base, wrap-up)', kit: 'desk', programmes: ['business-process-outsourcing'], objects: {
    'crm-search': o('empty', 'Customer search (account number)', 'Ukusesha ikhasimende (inombolo ye-akhawunti)', 'Ukukhangela umthengi (inombolo yeakhawunti)', 'Kliëntsoektog (rekeningnommer)'),
    'crm-record': o('hidden', 'Customer record', 'Irekhodi lekhasimende', 'Irekhodi lomthengi', 'Kliëntrekord'),
    'verify-dob': o('open', 'Verify date of birth', 'Qinisekisa usuku lokuzalwa', 'Qinisekisa umhla wokuzalwa', 'Verifieer geboortedatum'),
    'verify-address': o('open', 'Verify address', 'Qinisekisa ikheli', 'Qinisekisa idilesi', 'Verifieer adres'),
    'kb-refund': o('closed', 'Knowledge base: refunds', 'Isisekelo solwazi: ukubuyiselwa kwemali', 'Isiseko solwazi: ukubuyiselwa kwemali', 'Kennisbasis: terugbetalings'),
    'refund-log': o('ready', 'Log a refund request', 'Bhalisa isicelo sokubuyiselwa kwemali', 'Bhalisa isicelo sokubuyiselwa kwemali', 'Teken ’n terugbetalingsversoek aan'),
    'case-escalate': o('ready', 'Escalate to team leader', 'Dlulisela kumholi weqembu', 'Dlulisela kwinkokeli yeqela', 'Eskaleer na spanleier'),
    'wrap-note': o('empty', 'Wrap-up note', 'Inothi lokuqeda', 'Inqaku lokugqiba', 'Afsluitnota'),
    'wrap-billing': o('ready', 'Wrap-up code: billing', 'Ikhodi yokuqeda: ukukhokha', 'Ikhowudi yokugqiba: intlawulo', 'Afsluitkode: fakturering'),
    'wrap-other': o('ready', 'Wrap-up code: other', 'Ikhodi yokuqeda: okunye', 'Ikhowudi yokugqiba: okunye', 'Afsluitkode: ander'),
  } },
  // Conversation kit (Sprint 6.3): no objects; every step is a reply to what the customer says.
  'analyst-desk': { id: 'analyst-desk', title: 'Data desk (mail, raw data, summary sheet, charts, sharing)', kit: 'desk', programmes: ['data-analytics', 'end-user-computing-advanced'], objects: {
    'mail-request': o('unread', 'Request from the sales manager', 'Isicelo esivela kumphathi wezokuthengisa', 'Isicelo esivela kumphathi wentengiso', 'Versoek van die verkoopsbestuurder'),
    'ask-clarify': o('ready', 'Ask what the figures are for', 'Buza ukuthi izibalo zenzelwe ini', 'Buza ukuba amanani awantoni na', 'Vra waarvoor die syfers is'),
    'row-dup': o('dup', 'Duplicate order row', 'Umugqa we-oda ophindiwe', 'Umgca we-odolo ophindiweyo', 'Duplikaat-bestellingsry'),
    'row-blank': o('blank', 'Row with a blank region', 'Umugqa ongenaso isifunda', 'Umgca ongenayo ingingqi', 'Ry sonder streek'),
    'btn-dedupe': o('ready', 'Remove exact duplicates', 'Susa okuphindiwe', 'Susa ezifanayo', 'Verwyder duplikate'),
    'btn-flag': o('ready', 'Mark blank region as Unknown', 'Maka isifunda esingenalutho njengokungaziwa', 'Phawula ingingqi engenanto njengengaziwayo', 'Merk leë streek as Onbekend'),
    'btn-delete-blank': o('ready', 'Delete rows with blanks', 'Susa imigqa enezikhala', 'Cima imigca eneendawo ezingenanto', 'Skrap rye met spasies'),
    'check-total': o('ready', 'Compare with Finance’s total', 'Qhathanisa nesamba sezezimali', 'Thelekisa netotali yezemali', 'Vergelyk met Finansies se totaal'),
    'cell-total': o('empty', 'Total cell (B7)', 'Iseli yesamba (B7)', 'Iseli yetotali (B7)', 'Totaalsel (B7)'),
    'cell-lookup': o('empty', 'Manager lookup cell (C8)', 'Iseli yokufuna umphathi (C8)', 'Iseli yokukhangela umphathi (C8)', 'Bestuurder-opsoeksel (C8)'),
    'chart-bar': o('ready', 'Bar chart', 'Ishadi lemigoqo', 'Itshati yemivalo', 'Staafgrafiek'),
    'chart-pie': o('ready', 'Pie chart', 'Ishadi lephayi', 'Itshati yepayi', 'Sirkelgrafiek'),
    'chart-line': o('ready', 'Line chart', 'Ishadi lomugqa', 'Itshati yomgca', 'Lyngrafiek'),
    'note-add': o('ready', 'Note on the data’s limits', 'Inothi ngemikhawulo yedatha', 'Inqaku ngemida yedatha', 'Nota oor die data se beperkings'),
    'share-summary': o('ready', 'Send the summary and chart', 'Thumela isifinyezo neshadi', 'Thumela isishwankathelo netshati', 'Stuur die opsomming en grafiek'),
    'share-raw': o('ready', 'Send the raw export with ID numbers', 'Thumela idatha eluhlaza enezinombolo ze-ID', 'Thumela idatha ekrwada eneenombolo ze-ID', 'Stuur die rou uitvoer met ID-nommers'),
  } },
  'dev-desk': { id: 'dev-desk', title: 'Developer desk (board, code, tests, terminal, pull requests)', kit: 'desk', programmes: ['systems-development'], objects: {
    story: o('new', 'Story PAY-212', 'Indaba PAY-212', 'Ibali PAY-212', 'Storie PAY-212'),
    'code-line': o('bug', 'Line 2 of the code', 'Umugqa 2 wekhodi', 'Umgca 2 wekhowudi', 'Reël 2 van die kode'),
    tests: o('idle', 'Test results', 'Imiphumela yokuhlola', 'Iziphumo zovavanyo', 'Toetsresultate', true),
    term: o('ready', 'Terminal', 'Itheminali', 'Itheminali', 'Terminaal'),
    'pr-open': o('ready', 'Open pull request', 'Vula isicelo sokuhlanganisa', 'Vula isicelo sokudibanisa', 'Open trekversoek'),
    'line-secret': o('ok', 'Line 14 (API key)', 'Umugqa 14 (ukhiye we-API)', 'Umgca 14 (isitshixo se-API)', 'Reël 14 (API-sleutel)'),
    'line-sql': o('ok', 'Line 31 (database query)', 'Umugqa 31 (umbuzo wedathabheyisi)', 'Umgca 31 (umbuzo wedathabheyisi)', 'Reël 31 (databasisnavraag)'),
    'line-data': o('ok', 'Line 52 (test data)', 'Umugqa 52 (idatha yokuhlola)', 'Umgca 52 (idatha yovavanyo)', 'Reël 52 (toetsdata)'),
    'line-ok': o('ok', 'Line 60 (rename)', 'Umugqa 60 (ukuqamba kabusha)', 'Umgca 60 (ukuthiya ngokutsha)', 'Reël 60 (hernoem)'),
    'review-send': o('ready', 'Request changes', 'Cela izinguquko', 'Cela utshintsho', 'Versoek veranderinge'),
    'review-approve': o('ready', 'Approve', 'Gunyaza', 'Phumeza', 'Keur goed'),
  } },
  'code-desk': { id: 'code-desk', title: 'Test-first desk (story, code editor with tests, pull request)', kit: 'desk', programmes: ['systems-development'], objects: {
    'vat-story': o('new', 'Story TILL-41', 'Indaba TILL-41', 'Ibali TILL-41', 'Storie TILL-41'),
    'vat-code': o('starter', 'The code in vat.js', 'Ikhodi ku-vat.js', 'Ikhowudi ku-vat.js', 'Die kode in vat.js'),
    'vat-pr': o('ready', 'Open pull request', 'Vula isicelo sokuhlanganisa', 'Vula isicelo sokudibanisa', 'Open trekversoek'),
  } },
  'flight-desk': { id: 'flight-desk', title: 'Drone operations desk (job card, flight planner, take-off)', kit: 'desk', programmes: ['drone-piloting-repairs'], objects: {
    'job-card': o('new', 'Job card JOB-88', 'Ikhadi lomsebenzi JOB-88', 'Ikhadi lomsebenzi JOB-88', 'Werkkaart JOB-88'),
    plan: o('empty', 'Flight plan', 'Uhlelo lokundiza', 'Isicwangciso sokubhabha', 'Vlugplan'),
    takeoff: o('ready', 'Arm and take off', 'Lungisa bese undiza', 'Lungisa uze ubhabhe', 'Aktiveer en styg op'),
  } },
  'founder-desk': { id: 'founder-desk', title: 'Founder desk (interviews, costing, pipeline)', kit: 'desk', programmes: ['technopreneur'], objects: {
    'note-1': o('ok', 'Interview: Mrs Dube', 'Inhlolokhono: uNkk Dube', 'Udliwanondlebe: uNkskz Dube', 'Onderhoud: mev. Dube'),
    'note-2': o('ok', 'Interview: Mr Khumalo', 'Inhlolokhono: uMnu Khumalo', 'Udliwanondlebe: uMnu Khumalo', 'Onderhoud: mnr. Khumalo'),
    'note-3': o('ok', 'Key insight: 8 of 12', 'Ukuqonda okubalulekile: 8 kwabangu-12', 'Ingcaciso ephambili: 8 kwabali-12', 'Kerninsig: 8 uit 12'),
    problem: o('empty', 'Problem statement', 'Isitatimende senkinga', 'Ingxelo yengxaki', 'Probleemstelling'),
    'cell-breakeven': o('empty', 'Break-even cell (B4)', 'Iseli yokulingana (B4)', 'Iseli yokulingana (B4)', 'Gelykbreeksel (B4)'),
    'lead-dube': o('new', 'Dube General Dealer', 'Dube General Dealer', 'Dube General Dealer', 'Dube General Dealer'),
    'lead-khumalo': o('new', 'Khumalo Spaza', 'Khumalo Spaza', 'Khumalo Spaza', 'Khumalo Spaza'),
    'pilot-offer': o('ready', 'Offer a free 30-day pilot', 'Nikeza isivivinyo samahhala sezinsuku ezingu-30', 'Nika uvavanyo lwasimahla lweentsuku ezingama-30', 'Bied ’n gratis 30-dae-proeflopie'),
  } },
  'phone-call': { id: 'phone-call', title: 'Customer phone call (contact centre)', kit: 'talk', programmes: ['business-process-outsourcing', 'technical-support', 'systems-support'], objects: {} },
  'shop-counter': { id: 'shop-counter', title: 'Customer at the counter or on chat (repair shop)', kit: 'talk', programmes: ['laptop-pc-repair', 'cellphone-repair', 'technopreneur', 'drone-piloting-repairs'], objects: {} },
  // P2a: the coding workbench. One job, one file, checks; "code" reports pass, "why" is the learner's own explanation.
  'code-workbench': { id: 'code-workbench', title: 'Coding workbench (write, fix and test code)', kit: 'code', programmes: ['javascript-programmer', 'python-programmer', 'cpp-programmer', 'spatial-data-scientist'], objects: {
    code: o('ready', 'Your code', 'Ikhodi yakho', 'Ikhowudi yakho', 'Jou kode'),
    why: o('empty', 'Why it broke', 'Kungani kwaphuka', 'Kutheni kwaphuka', 'Hoekom dit gebreek het'),
  } },
  // P4-1: the security log desk. Logs made by the engine from a seed, one attack trail hidden in the noise.
  'soc-logs': { id: 'soc-logs', title: 'Security log investigation (find the attack in the logs)', kit: 'logs', programmes: ['cybersecurity-defender'], objects: {
    ip: o('empty', "Attacker's IP address", 'Ikheli le-IP lomhlaseli', 'Idilesi ye-IP yomhlaseli', 'Aanvaller se IP-adres'),
    technique: o('empty', 'The technique', 'Indlela', 'Indlela', 'Die tegniek'),
    first: o('empty', 'The first line of the attack', 'Umugqa wokuqala wokuhlasela', 'Umgca wokuqala wohlaselo', 'Die eerste reël van die aanval'),
    detail: o('empty', 'The detail', 'Imininingwane', 'Iinkcukacha', 'Die besonderheid'),
    action: o('empty', 'Your response', 'Impendulo yakho', 'Impendulo yakho', 'Jou reaksie'),
    why: o('empty', 'Incident note', 'Inothi lesehlakalo', 'Inqaku lesiganeko', 'Voorvalnota'),
  } },
  // P4-2: the business numbers desk. A township business case made by the engine from a seed.
  'biz-numbers': { id: 'biz-numbers', title: 'Business numbers (costs, break-even, profit, capital)', kit: 'biz', programmes: ['technopreneur'], objects: {
    fixed: o('empty', 'Monthly fixed costs', 'Izindleko ezingaguquki zenyanga', 'Iindleko ezisisigxina zenyanga', 'Maandelikse vaste koste'),
    contribution: o('empty', 'Contribution per sale', 'Umnikelo ngokuthengiswa ngakunye', 'Igalelo ngentengiso nganye', 'Bydrae per verkoping'),
    breakeven: o('empty', 'Break-even point', 'Iphuzu lokulingana', 'Inqaku lokulingana', 'Gelykbreekpunt'),
    worst: o('empty', 'Worst-case profit', 'Inzuzo esimweni esibi kakhulu', 'Inzuzo kwimeko embi kakhulu', 'Slegste-geval wins'),
    capital: o('empty', 'Start-up capital', 'Imali yokuqala', 'Imali yokuqalisa', 'Aanvangskapitaal'),
    decision: o('empty', 'Your advice', 'Iseluleko sakho', 'Icebiso lakho', 'Jou advies'),
    why: o('empty', 'Note to the owner', 'Inothi kumnikazi', 'Inqaku kumnini', 'Nota aan die eienaar'),
  } },
  // U2-4a: the command-line troubleshooter. A PC with one network fault, made by the engine from a seed.
  'net-cli': { id: 'net-cli', title: 'Network troubleshooting at the command prompt (ipconfig, ping, nslookup)', kit: 'cli', programmes: ['technical-support', 'systems-support'], objects: {
    fault: o('empty', 'The fault', 'Iphutha', 'Impazamo', 'Die fout'),
    evidence: o('empty', 'The command that showed it', 'Umyalo owakubonisa', 'Umyalelo owakubonisayo', 'Die opdrag wat dit gewys het'),
    fix: o('broken', 'The connection', 'Uxhumano', 'Uqhagamshelwano', 'Die verbinding'),
    test: o('empty', 'Proof it works', 'Ubufakazi bokuthi kuyasebenza', 'Ubungqina bokuba kuyasebenza', 'Bewys dat dit werk'),
    note: o('empty', 'Ticket note', 'Inothi lethikithi', 'Inqaku letikiti', 'Kaartjienota'),
  } },
  // U2-4b: the network builder. An office's devices by room, cabled and set up by the learner (or fixed).
  'net-build': { id: 'net-build', title: 'Network builder (cable and set up an office network, or fix one)', kit: 'build', programmes: ['technical-support', 'systems-support'], objects: {
    connect: o('empty', 'The cabling', 'Ukuxhunywa kwamakhebula', 'Ukuqhagamshelwa kweentambo', 'Die bekabeling'),
    address: o('empty', 'The addresses', 'Amakheli', 'Iidilesi', 'Die adresse'),
    fault: o('empty', 'The fault', 'Iphutha', 'Impazamo', 'Die fout'),
    fix: o('broken', 'The network', 'Inethiwekhi', 'Inethiwekhi', 'Die netwerk'),
    test: o('empty', 'Proof it works', 'Ubufakazi bokuthi kuyasebenza', 'Ubungqina bokuba kuyasebenza', 'Bewys dat dit werk'),
    note: o('empty', 'Handover note', 'Inothi lokudlulisa', 'Inqaku lokunikezela', 'Oorhandigingsnota'),
  } },
  // U2-4e: the workshop safety walk and preventive maintenance (US 114636).
  'safety-walk': { id: 'safety-walk', title: 'Workshop safety walk and preventive maintenance', kit: 'safety', programmes: ['technical-support', 'laptop-pc-repair', 'systems-support'], objects: {
    workshop: o('empty', 'The workshop', 'Indawo yokusebenzela', 'Iworkshop', 'Die werkswinkel'),
    log: o('empty', 'Maintenance log', 'Irekhodi lokunakekela', 'Irekhodi lolondolozo', 'Onderhoudslogboek'),
  } },
  // U2-4d: the help-desk shift. A queue of tickets, each fixed at the desk its fault needs.
  'helpdesk-shift': { id: 'helpdesk-shift', title: 'Help-desk shift (ticket queue, priorities, service levels)', kit: 'shift', programmes: ['technical-support', 'systems-support'], objects: {
    queue: o('empty', 'The ticket queue', 'Uhlu lwamathikithi', 'Uluhlu lweetikiti', 'Die kaartjie-tou'),
    handover: o('empty', 'Shift handover', 'Ukudlulisela umsebenzi', 'Ukunikezela ngomsebenzi', 'Skofoorhandiging'),
  } },
  // U2-4c: the Windows fix-it desk. A user's PC with one fault, made by the engine from a seed.
  'win-desk': { id: 'win-desk', title: 'Windows fix-it (Device Manager, Services, Task Manager, Storage, Event Viewer)', kit: 'win', programmes: ['technical-support', 'systems-support'], objects: {
    fault: o('empty', 'The fault', 'Iphutha', 'Impazamo', 'Die fout'),
    evidence: o('empty', 'The tool that showed it', 'Ithuluzi elakubonisa', 'Isixhobo esakubonisayo', 'Die hulpmiddel wat dit gewys het'),
    fix: o('broken', 'The PC', 'I-PC', 'I-PC', 'Die rekenaar'),
    verify: o('empty', 'Check it works', 'Hlola ukuthi kuyasebenza', 'Jonga ukuba kuyasebenza', 'Kyk of dit werk'),
    note: o('empty', 'Ticket note', 'Inothi lethikithi', 'Inqaku letikiti', 'Kaartjienota'),
  } },
  // P2b-3: the Git simulator. One job on a small repository; "git" reports pass when every goal is met.
  'git-terminal': { id: 'git-terminal', title: 'Git terminal (branches, merges, pull requests)', kit: 'git', programmes: ['javascript-programmer', 'python-programmer', 'cpp-programmer'], objects: {
    // Not shown to learners (a Git job has no objects to tap), so one label: the app bundles this catalogue.
    git: o('ready', 'Your repository', 'Your repository', 'Your repository', 'Your repository'),
  } },
};

/** Object id → start state, per scene (what the scenario engine needs). */
export const SCENES: Record<string, Record<string, string>> = Object.fromEntries(
  Object.entries(SCENE_INFO).map(([id, s]) => [id, Object.fromEntries(Object.entries(s.objects).map(([k, v]) => [k, v.start]))]),
);

/** An object's label in a language (English if there is none). */
export function objectLabel(scene: string, id: string, locale: string): string {
  const obj = SCENE_INFO[scene]?.objects[id];
  return obj ? obj.label[(locale as SceneLocale)] || obj.label.en : id;
}

/** The objects a learner can touch, for the 2D view (shown-only objects like screens are left out). */
export function touchableIn(scene: string): string[] {
  return Object.entries(SCENE_INFO[scene]?.objects ?? {}).filter(([, v]) => !v.display).map(([k]) => k);
}
