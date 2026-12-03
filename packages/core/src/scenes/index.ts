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
/** `kit`: bench (3D, the default) or desk (simulated desktop apps, Sprint 6.2). */
export interface SceneInfo { id: string; title: string; programmes: string[]; kit?: 'bench' | 'desk' | 'talk'; detail_kb?: number; objects: Record<string, SceneObject> }

const o = (start: string, en: string, zu: string, xh: string, af: string, display = false): SceneObject => ({ start, label: { en, zu, xh, af }, ...(display ? { display } : {}) });

export const SCENE_INFO: Record<string, SceneInfo> = {
  'pc-bench': { id: 'pc-bench', title: 'PC repair bench', programmes: ['technical-support', 'laptop-pc-repair'], objects: {
    'pc-power': o('idle', 'PC power button', 'Inkinobho yokuvula i-PC', 'Iqhosha lokuvula i-PC', 'Rekenaar se aan-knoppie'),
    'wall-switch': o('on', 'Wall socket switch', 'Iswishi yesokhethi lodonga', 'Iswitshi yesokethi eludongeni', 'Muurprop-skakelaar'),
    strap: o('off', 'Antistatic wrist strap', 'Ibhande lesihlakala elivimbela ugesi omile', 'Ibhanti lesihlahla elithintela umbane ongashukumiyo', 'Antistatiese polsband'),
    'case-panel': o('closed', 'Side panel of the case', 'Uhlangothi lwekhesi', 'Icala lekhesi', 'Sypaneel van die kas'),
    'ram-old': o('in', 'Faulty RAM stick', 'I-RAM enephutha', 'I-RAM enempazamo', 'Foutiewe RAM-stokkie'),
    'ram-new': o('bench', 'New RAM stick', 'I-RAM entsha', 'I-RAM entsha', 'Nuwe RAM-stokkie'),
    'slot-a1': o('full', 'Memory slot A1', 'Isikhala sememori A1', 'Indawo yememori A1', 'Geheuegleuf A1'),
    monitor: o('off', 'Monitor', 'Isikrini', 'Isikrini', 'Monitor', true),
    screwdriver: o('bench', 'Screwdriver', 'Isikulufo', 'Isikrufu', 'Skroewedraaier'),
    'psu-cable': o('in', 'Power cable at the back', 'Ikhebuli lamandla ngemuva', 'Intambo yombane ngasemva', 'Kragkabel agter'),
  } },
  'laptop-bench': { id: 'laptop-bench', title: 'Laptop repair bench', programmes: ['laptop-pc-repair', 'technical-support'], objects: {
    'wall-switch': o('on', 'Wall socket switch', 'Iswishi yesokhethi lodonga', 'Iswitshi yesokethi eludongeni', 'Muurprop-skakelaar'),
    charger: o('in', 'Laptop charger', 'Ishaja ye-laptop', 'Itshaja ye-laptop', 'Skootrekenaarlaaier'),
    strap: o('off', 'Antistatic wrist strap', 'Ibhande lesihlakala elivimbela ugesi omile', 'Ibhanti lesihlahla elithintela umbane ongashukumiyo', 'Antistatiese polsband'),
    'laptop-lid': o('open', 'Laptop lid', 'Isivalo se-laptop', 'Isiciko se-laptop', 'Skootrekenaardeksel'),
    'laptop-power': o('off', 'Laptop power button', 'Inkinobho yamandla ye-laptop', 'Iqhosha lombane le-laptop', 'Skootrekenaar-kragknoppie'),
    'bottom-panel': o('closed', 'Bottom cover', 'Isembozo esingezansi', 'Isigqubuthelo esingezantsi', 'Onderste deksel'),
    battery: o('connected', 'Internal battery connector', 'Isixhumi sebhethri sangaphakathi', 'Isidibanisi sebhetri sangaphakathi', 'Interne batteryverbinding'),
    'ssd-old': o('in', 'Failing SSD', 'I-SSD ehlulekayo', 'I-SSD esilelayo', 'Foutiewe SSD'),
    'ssd-new': o('bench', 'New SSD', 'I-SSD entsha', 'I-SSD entsha', 'Nuwe SSD'),
    'm2-slot': o('full', 'M.2 slot', 'Isikhala se-M.2', 'Isithuba se-M.2', 'M.2-gleuf'),
    screwdriver: o('bench', 'Precision screwdriver', 'Isikulufo esincane', 'Isikrufu esincinci', 'Presisie-skroewedraaier'),
    multimeter: o('bench', 'Multimeter', 'I-multimeter', 'I-multimeter', 'Multimeter'),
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
  } },
  'server-room': { id: 'server-room', title: 'Server room', programmes: ['systems-support'], objects: {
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
  'phone-call': { id: 'phone-call', title: 'Customer phone call (contact centre)', kit: 'talk', programmes: ['business-process-outsourcing', 'technical-support', 'systems-support'], objects: {} },
  'shop-counter': { id: 'shop-counter', title: 'Customer at the counter or on chat (repair shop)', kit: 'talk', programmes: ['laptop-pc-repair', 'cellphone-repair', 'technopreneur', 'drone-piloting-repairs'], objects: {} },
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
