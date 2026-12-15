# Análisis unificado de las promesas oficiales de Luciano Nakis / Lista Roja.
# Fuentes: S## = diapositiva del video de la plataforma, W# = propuesta N de la
# web de Lista Roja, E### = idea oficial relevada por eleccionesrojo.com.
# Criterios: skill election-proposals-commitments (regla de oro, tangibilidad,
# atomicidad, compromiso vs. objetivo). Sin compromisos => no verificable, con motivo.

FUT = 'Fútbol profesional'
JUV = 'Fútbol formativo'
GOB = 'Gobierno, transparencia y participación'
ECO = 'Economía y finanzas'
INF = 'Estadio e infraestructura'
SOC = 'Socios, hinchas y peñas'
COM = 'Educación y comunidad'


def C(text, kind='commitment', mv=None, mu=None, dl=None, due=None):
    # dl = plazo en texto; due = fecha límite concreta (YYYY-MM-DD) para calcular vencimiento y retraso.
    return dict(kind=kind, description=text, metric_value=mv, metric_unit=mu, deadline=dl, due_date=due)


def G(text, mv=None, mu=None, dl=None, due=None):
    return C(text, 'goal', mv, mu, dl, due)


def P(area, title, srcs, commits=(), reason=None):
    assert bool(commits) != bool(reason), title
    return dict(area=area, title=title, srcs=srcs.split(), commitments=list(commits), reason=reason)


PROPOSALS = [
    # ─── Fútbol profesional ──────────────────────────────────────────────
    P(FUT, 'Estructura profesional del fútbol, de inferiores a Primera', 'S06 S07 S08 S09 E008 E024 E021 E026', [
        C('Designar a Damián Albil como director deportivo.'),
        C('Designar a Jorge Fleitas como secretario técnico.'),
        C('Designar a Hermes Desio como director general de divisiones inferiores.'),
        C('Crear un departamento de scouting (observación, estadística e informes de jugadores).'),
        C('Crear un departamento de análisis de rendimiento (análisis técnico y táctico).'),
        C('Crear un departamento de alto rendimiento (monitoreo físico e indicadores).'),
        C('Sumar un segundo preparador físico al cuerpo técnico de Primera.'),
    ]),
    P(FUT, 'Ordenar la conducción deportiva y construir una identidad futbolística estable', 'W3 E009 E022',
      reason='Declara objetivos de orden y coherencia ("unificar criterios", "identidad futbolística") sin un entregable verificable; la estructura concreta está en la promesa anterior.'),
    P(FUT, 'Inyección económica inicial para armar el plantel profesional', 'E010',
      reason='No dice cuánto dinero, de dónde sale ni para cuántos jugadores.'),
    P(FUT, 'Incorporar entre 4 y 6 refuerzos titulares', 'E006 E014', [
        G('Incorporar entre 4 y 6 refuerzos para el plantel profesional.', 4, 'refuerzos (mínimo)', 'Primer mercado de pases de la gestión', '2027-03-01'),
    ]),
    P(FUT, 'Contratar 2 refuerzos menos e invertir en inferiores', 'E039',
      reason='"Dos menos" no tiene una base de comparación definida y no dice cuánto se invertiría en inferiores.'),
    P(FUT, 'No contratar refuerzos donde haya un juvenil en condiciones', 'E051',
      reason='Que un juvenil esté "en condiciones" es una valoración subjetiva.'),
    P(FUT, 'Armar un equipo competitivo y protagonista', 'E015 E043 E031',
      reason='"Competitivo" y "protagonista" son valoraciones; el criterio verificable (copas) está en otra promesa.'),
    P(FUT, 'Jugar siempre las copas internacionales', 'E049', [
        G('Clasificar a la Copa Sudamericana en cada temporada del mandato.', None, None, 'Cada temporada 2027-2030'),
        G('Clasificar a la Copa Libertadores durante el mandato.', None, None, 'Fin del mandato', '2030-12-14'),
    ]),
    P(FUT, 'Conseguir sponsors para armar equipos campeones', 'E055',
      reason='No nombra sponsors, montos ni un resultado deportivo concreto.'),
    P(FUT, 'Gabriel Milito como entrenador', 'E003 E019 E042 E044', [
        G('Que Gabriel Milito dirija a Independiente durante el mandato.', None, None, 'Fin del mandato', '2030-12-14'),
    ]),
    P(FUT, 'No poner un entrenador interino', 'E007 E047', [
        C('No designar un entrenador interino para el plantel profesional.'),
    ]),
    P(FUT, 'Repatriar a Emiliano Martínez y Nicolás Tagliafico', 'E023',
      reason='Solo promete "intentarlo", sin compromiso de resultado.'),
    P(FUT, 'Acercar al club a figuras que puedan volver', 'E004',
      reason='No nombra a nadie ni define qué significa "acercar".'),
    P(FUT, 'Traer jugadores de Europa sin un buen presente', 'E048',
      reason='Describe un perfil de búsqueda, no una incorporación concreta.'),
    P(FUT, 'Decidir cada incorporación en una mesa técnica con análisis previo', 'E005 E025 E028',
      reason='Es una regla interna de decisión sin registro público que permita verificar si se aplicó.'),
    P(FUT, 'Buscar jugadores según perfiles por posición', 'E052',
      reason='Proceso interno de scouting sin un entregable público.'),
    P(FUT, 'No comprar jugadores cuando el club no tiene plata', 'E053',
      reason='"No tener plata" no tiene un umbral definido.'),
    P(FUT, 'Anticiparse al mercado para pagar menos por los jugadores', 'E000',
      reason='Intención de negociación sin un mecanismo ni una cifra verificable.'),
    P(FUT, 'Sumar más gente a la búsqueda de jugadores', 'E002',
      reason='No dice cuántas personas ni en qué estructura.'),
    P(FUT, 'Reducir la cantidad de contratos de jugadores', 'E011', [
        C('Reducir la cantidad de contratos profesionales vigentes respecto de diciembre de 2026.'),
    ]),
    P(FUT, 'Achicar el plantel y subir 5 o 6 juveniles a Primera', 'E050',
      reason='Lo planteó Enzo Trossero como opinión personal ("a mi criterio"), no como compromiso de la gestión.'),
    P(FUT, 'Reorganizar el plantel en 2 o 3 mercados de pases', 'E017',
      reason='"Reorganizar" no tiene un criterio de cumplimiento.'),
    P(FUT, 'Analizar a cada jugador antes de rescindirle el contrato', 'E012',
      reason='Proceso interno sin registro verificable.'),
    P(FUT, 'Dar lugar y continuidad a los juveniles en Primera', 'E033 E054',
      reason='No fija cantidad de juveniles, minutos ni plazos.'),
    P(FUT, 'Protocolo de evaluaciones físicas para todo el club', 'E013',
      reason='Es un protocolo interno sin publicación prevista: no hay forma de verificarlo desde afuera.'),
    P(FUT, 'Responsable de seguimiento de los jugadores a préstamo', 'E018', [
        C('Designar un responsable de scouting dedicado solo a los jugadores cedidos a préstamo.'),
    ]),
    P(FUT, 'Potenciar las áreas médica, de kinesiología y de psicología', 'E027',
      reason='"Potenciar" no dice con qué recursos ni con qué resultado.'),
    P(FUT, 'Evaluar la capacitación de todos los profes del club', 'E040',
      reason='Evaluación interna sin resultado público.'),
    P(FUT, 'Ricardo Bochini sigue trabajando en el club', 'E020', [
        G('Que Ricardo Bochini siga trabajando en el club desde el inicio de la gestión.', None, None, 'Inicio de la gestión', '2026-12-14'),
    ]),
    P(FUT, 'Recibir a exjugadores, expresidentes y exentrenadores', 'E016',
      reason='Disposición personal de puertas abiertas, no verificable.'),
    P(FUT, 'Hablar con los jugadores que terminan contrato (Rey, Marcone y otros)', 'E045 E046',
      reason='Promete conversaciones, no una decisión concreta.'),
    P(FUT, 'Que quienes deciden en el fútbol tengan cargo y oficina', 'E035',
      reason='No dice qué cargos ni quiénes.'),
    P(FUT, 'Levantar las inhibiciones y pagar las deudas que las provocan', 'E029 E031 E032 E037 E030', [
        C('Levantar las inhibiciones que impiden registrar jugadores.'),
        C('Pagar la deuda por el pase de Kevin Lomónaco.'),
    ]),
    P(FUT, 'Investigar las ventas de Ávalos, Lomónaco y Gutiérrez', 'E038', [
        C('Publicar la información faltante sobre las ventas de Ávalos, Lomónaco y Gutiérrez.'),
    ]),
    P(FUT, 'Cuadrangular en Estados Unidos', 'E001', [
        C('Jugar un cuadrangular amistoso en Estados Unidos.'),
    ]),

    # ─── Representantes ──────────────────────────────────────────────────
    P(FUT, 'Protocolo de comisiones a representantes', 'E057', [
        C('Aprobar un protocolo de comisiones a representantes con monto o porcentaje fijo.'),
    ]),
    P(FUT, 'Representantes fuera del vestuario y de los entrenamientos', 'E059', [
        C('Prohibir la presencia de representantes en los entrenamientos y en la puerta del vestuario en Villa Domínico.'),
    ]),
    P(FUT, 'Evitar que pocos representantes monopolicen los jugadores', 'E036 E056',
      reason='No fija un límite de jugadores por representante.'),
    P(FUT, 'Comprar y vender jugadores a otros clubes', 'E058',
      reason='Describe la actividad normal del mercado de pases, sin una operación concreta.'),

    # ─── Fútbol formativo ────────────────────────────────────────────────
    P(JUV, 'Formar jugadores, formar personas: proyecto de fútbol infanto-juvenil', 'S10 W4 E065 E066 E071 E076 E078 E079 E080',
      reason='Enumera dimensiones (técnica, emocional, neurociencia, psicopedagogía, asistencia social) sin un programa, estructura o cifra concreta.'),
    P(JUV, 'Línea de sucesión de juveniles hacia Primera', 'E041',
      reason='Metodología interna sin entregable público.'),
    P(JUV, 'Área de captación en barrios y clubes de barrio', 'E063', [
        C('Crear un área de captación de juveniles que trabaje en barrios y clubes de barrio.'),
    ]),
    P(JUV, 'Vehículos para los juveniles', 'E064', [
        C('Comprar vehículos para llevar a los juveniles a la escuela y a salidas fuera de Avellaneda.'),
    ]),
    P(JUV, 'Profesionales y alimentación para los juveniles', 'E062',
      reason='Enumera profesionales (psicólogos, médicos, preparadores) sin cantidades ni estructura nueva.'),
    P(JUV, 'Más partidos y torneos para las inferiores', 'E060',
      reason='No nombra torneos ni cantidad de partidos.'),
    P(JUV, 'Escuchar a los entrenadores de inferiores', 'E067',
      reason='Promete conversaciones, sin un resultado verificable.'),
    P(JUV, 'Más actividades fuera del predio para los chicos de la pensión', 'E068',
      reason='No dice qué actividades ni con qué frecuencia.'),
    P(JUV, 'Mantener a Matheu y Tuzzio en la Tercera', 'E069', [
        C('Mantener a Carlos Matheu y Eduardo Tuzzio como entrenadores de la Tercera.'),
    ]),
    P(JUV, 'Pensión de juveniles cerca del estadio y del colegio', 'E070 E077', [
        C('Ubicar la pensión de juveniles cerca del estadio y del colegio del club.'),
    ]),

    # ─── Economía y finanzas ─────────────────────────────────────────────
    P(ECO, 'Ningún dirigente presta dinero al club', 'S04 W2 E090', [
        C('No tomar préstamos de dirigentes del club.'),
    ]),
    P(ECO, 'No gastar más de lo que ingresa', 'E089 E106', [
        C('Cerrar cada ejercicio sin déficit (gastos no mayores que los ingresos).'),
    ]),
    P(ECO, 'Honrar las deudas heredadas', 'W1 E091 E105', [
        C('Cumplir los acuerdos de pago de las deudas heredadas.'),
    ]),
    P(ECO, 'Reestructurar la deuda después de la auditoría', 'E092 E093', [
        C('Reestructurar la deuda del club con acreedores (jugadores y clubes) después de la auditoría.'),
    ]),
    P(ECO, 'Metas anuales de reducción de la deuda', 'E104',
      reason='No dice cuánto reducir ni promete publicar las metas, así que no se puede verificar si se fijaron o se cumplieron.'),
    P(ECO, 'Publicar cada cuota pagada de los acuerdos de deuda', 'E102', [
        C('Publicar cada cuota pagada de los acuerdos de deuda, indicando quién la contrajo y en qué mandato.'),
    ]),
    P(ECO, 'Pagar primero los sueldos y el aguinaldo', 'E095 E096', [
        C('Pagar los sueldos de noviembre y el aguinaldo de los trabajadores al asumir.'),
    ]),
    P(ECO, 'Renegociar la deuda del juicio de Gonzalo Verón', 'E098', [
        C('Renegociar la deuda por el juicio de Gonzalo Verón.'),
    ]),
    P(ECO, 'Viajar a Paraguay y a la FIFA como primera medida', 'E099', [
        C('Viajar a Paraguay y a la FIFA para negociar las deudas antes de reunirse con los demás acreedores.'),
    ]),
    P(ECO, 'No comprometer ingresos de la gestión siguiente', 'E097', [
        C('No cobrar por adelantado ingresos que correspondan a después del mandato (diciembre 2030).'),
    ]),
    P(ECO, 'Gerente financiero a cargo de los números', 'E101', [
        C('Designar un gerente financiero a cargo de los números del club.'),
    ]),
    P(ECO, 'Todos los cobros y pagos bancarizados', 'E103', [
        C('Hacer todos los cobros y pagos del club por medios bancarios (banco, transferencia o tarjeta).'),
    ]),
    P(ECO, 'Sumar 10.000 socios que paguen la cuota', 'E100', [
        G('Sumar 10.000 socios que paguen la cuota.', 10000, 'socios nuevos que pagan la cuota'),
    ]),
    P(ECO, 'No aumentar la cuota al comienzo de la gestión', 'E130',
      reason='"Al comienzo" no define un plazo: cualquier aumento podría quedar fuera de ese "comienzo".'),
    P(ECO, 'Llevar los ingresos por la camiseta a una base de 10', 'E107', [
        G('Llevar los ingresos por publicidad en la camiseta a una base de 10 (hoy estimada en 3 a 3,5).', 10, 'ingresos por camiseta (unidad no especificada en la fuente)'),
    ]),
    P(ECO, 'Sponsors de camiseta ya acordados', 'E111 E121', [
        C('Anunciar los 2 nuevos sponsors de la camiseta apenas asumida la gestión.'),
        G('Sumar un sponsor en la espalda de la camiseta con contrato por 4 años.', 4, 'años de contrato'),
    ]),
    P(ECO, 'Sergio Agüero a cargo de las relaciones internacionales', 'E112', [
        C('Designar a Sergio Agüero a cargo de las relaciones internacionales y los convenios con clubes del exterior.'),
    ]),
    P(ECO, 'Sponsors de primer nivel a través de Agüero', 'E115',
      reason='"Alto nivel" es una valoración y no se nombran empresas.'),
    P(ECO, 'Acuerdos con clubes del exterior y amistosos internacionales', 'E108',
      reason='Enumera tipos de acuerdos sin nombrar ninguno ni una cantidad.'),
    P(ECO, 'Documental anual sobre el club', 'E109', [
        C('Producir cada año un documental sobre el club para comercializarlo.'),
    ]),
    P(ECO, 'No vender el nombre del estadio', 'E110', [
        C('No vender los derechos de nombre del estadio.'),
    ]),
    P(ECO, 'Llevar a la justicia el contrato de sponsor con cobro adelantado', 'E113', [
        C('Llevar a la justicia el contrato del sponsor de la camiseta si se extendió un año con cobro adelantado.'),
    ]),
    P(ECO, 'Sin publicidad de apuestas', 'E114', [
        C('No firmar contratos de publicidad con casas de apuestas.'),
    ]),
    P(ECO, 'Sentido común, comunicación y marketing como pilares', 'E120',
      reason='Declaración de principios sin acción concreta.'),

    # ─── Gobierno, transparencia y participación ─────────────────────────
    P(GOB, 'Auditoría general al inicio de la gestión', 'S05 W1 E123 E127 E134 E138 E137 E139 E140 E141 E128', [
        C('Hacer una auditoría general (financiera, patrimonial y contractual) al inicio de la gestión.'),
        C('Encargar la auditoría a la Universidad de Buenos Aires mediante un convenio.'),
        C('Presentar la auditoría a los socios en una asamblea extraordinaria abierta en el estadio.'),
    ]),
    P(GOB, 'Llevar a la justicia las irregularidades', 'W1 E125 E133 E141 E142', [
        C('Denunciar ante la justicia las irregularidades que surjan de la auditoría.'),
    ]),
    P(GOB, 'Auditar también la propia gestión', 'E132 E151 E146', [
        C('Auditar cada año la propia gestión con la Universidad de Buenos Aires.'),
        C('Designar un auditor interno durante la gestión.'),
        C('Presentar a los socios un informe del auditor interno cada 3 meses.'),
    ]),
    P(GOB, 'Sistema de gestión auditable en los primeros 30 días', 'E131',
      reason='"Sistema de gestión auditable" no describe qué es ni qué publica; el plazo de 30 días no alcanza para hacerlo verificable.'),
    P(GOB, 'Nuevo modelo de gestión profesional', 'S04 S05 W2 E163',
      reason='"Profesionalizar", "software de gestión y KPIs" y "objetivos de corto, mediano y largo plazo" se nombran sin decir cuáles.'),
    P(GOB, 'Programa de transparencia', 'S05 S11 W5 E135 E143 E144', [
        C('Publicar un portal público con los ingresos, egresos y obras del club, dentro de Rojo Play.'),
        C('Aprobar un reglamento de contrataciones de bienes y servicios con competencia entre oferentes.'),
    ]),
    P(GOB, 'Informe semanal por mail a los socios', 'E147', [
        C('Enviar a los socios un informe semanal por mail sobre lo que pasa en el club.'),
    ]),
    P(GOB, 'Los socios, los primeros en enterarse', 'E170',
      reason='Principio de comunicación sin mecanismo concreto.'),
    P(GOB, 'Reuniones abiertas con los socios cada 3 meses', 'S16 W12 E136 E145', [
        C('Hacer reuniones abiertas con los socios cada 3 meses en el estadio, con informes por área y rendición de cuentas.'),
    ]),
    P(GOB, 'Elecciones y asambleas en el estadio', 'S16 W12 E152', [
        C('Hacer las elecciones y las asambleas del club en el Estadio Libertadores de América.'),
    ]),
    P(GOB, 'Reforma del estatuto', 'S05 W11 E148 E149 E154 E119 E094', [
        C('Crear una subcomisión de reforma del estatuto integrada por todas las agrupaciones del club.'),
        C('Llevar a asamblea una reforma integral del estatuto.'),
        C('Incluir en el estatuto que una gestión saliente no pueda pedir adelantos de derechos o de patrocinios.'),
    ]),
    P(GOB, 'Seguir siendo una asociación civil, no una empresa', 'E164 E166', [
        C('Mantener al club como asociación civil sin fines de lucro, sin convertirlo en sociedad anónima deportiva.'),
    ]),
    P(GOB, 'Conservar lo que funciona y a quienes trabajan bien', 'E122 E124',
      reason='No dice qué ni a quiénes.'),
    P(GOB, 'Revisar el estado de la mutual', 'E126',
      reason='Promete una revisión sin resultado comprometido.'),
    P(GOB, 'Revisar los predios cedidos o concesionados', 'E150',
      reason='Promete una revisión sin resultado comprometido.'),
    P(GOB, 'Invitar a Bertoni, Islas y Gaudio a participar', 'E155',
      reason='La invitación no es verificable y no compromete ningún cargo.'),
    P(GOB, 'Papel protagónico de las mujeres en la conducción', 'E156',
      reason='No fija cargos ni proporción.'),
    P(GOB, 'Comisión Directiva que cubra todas las áreas', 'E157',
      reason='No dice qué áreas ni cómo se reparten.'),
    P(GOB, 'Presidente a tiempo completo', 'E158',
      reason='Dedicación personal no verificable.'),
    P(GOB, 'Dirigentes atendiendo a los socios en la sede, el estadio y los predios', 'E159 E165',
      reason='No fija días, horarios ni lugares de atención.'),
    P(GOB, 'Lista con gente nueva y con tiempo para el club', 'E160 E161',
      reason='Se refiere al armado de la lista electoral, no a un acto de gobierno.'),
    P(GOB, 'Diálogo con los socios vitalicios', 'E162',
      reason='No describe un mecanismo ni una frecuencia.'),
    P(GOB, 'Formar a su sucesor', 'E167',
      reason='Intención sin forma de verificación.'),
    P(GOB, 'Acreditar solo a medios partidarios que sean socios', 'E168', [
        C('Acreditar solo a medios partidarios cuyos integrantes sean socios del club.'),
    ]),
    P(GOB, 'Mesas de diálogo con periodistas partidarios', 'E169',
      reason='No fija frecuencia ni formato.'),

    # ─── AFA / CONMEBOL ──────────────────────────────────────────────────
    P(GOB, 'Reducir la sanción de la CONMEBOL ante el TAS', 'E087 E082',
      reason='Promete esfuerzo en un trámite ya iniciado, sin comprometer un resultado.'),
    P(GOB, 'Pasar de prosecretario a vicepresidente de la AFA', 'E083', [
        C('Dejar el cargo de prosecretario de la AFA por el ascenso y asumir como vicepresidente.'),
    ]),
    P(GOB, 'Conservar un eventual cargo en la FIFA o la CONMEBOL', 'E084',
      reason='Depende de un cargo "eventual" que hoy no existe.'),
    P(GOB, 'No quejarse en público de los arbitrajes', 'E085 E086', [
        C('No hacer reclamos públicos por arbitrajes; plantearlos solo dentro de la AFA.'),
    ]),
    P(GOB, 'Buena relación con la AFA, la CONMEBOL y la FIFA', 'E088',
      reason='"Buena relación" es una valoración.'),

    # ─── Estadio e infraestructura ───────────────────────────────────────
    P(INF, 'Plan integral de infraestructura por etapas', 'S15 W10 E171 E173',
      reason='Organiza las obras en "corto, mediano y largo plazo" sin fechas ni montos; las obras concretas están en las promesas siguientes.'),
    P(INF, 'Terminar, ampliar y techar el estadio', 'S15 W10 E172', [
        C('Recuperar las tribunas Pavoni y Santoro del estadio.'),
        G('Llevar la capacidad del estadio a más de 55.000 espectadores.', 55000, 'espectadores'),
        C('Construir una cubierta (techo) sobre las tribunas del estadio.'),
        C('Ampliar las plateas del estadio.'),
    ]),
    P(INF, 'Arena multipropósito (microestadio)', 'S15 E183 E180', [
        G('Construir un recinto multipropósito para fútbol, vóley y básquet con capacidad para 12.000 a 15.000 personas.', 12000, 'personas de capacidad (mínimo)'),
    ]),
    P(INF, 'Ciudad deportiva', 'S15 E061',
      reason='Se nombra ("Ciudad Deportiva", "Ciudad Roja") sin decir qué incluye, dónde ni cuándo.'),
    P(INF, 'Modernizar las sedes', 'S15',
      reason='"Modernización de los espacios institucionales" sin obras concretas.'),
    P(INF, 'Baños del estadio', 'E129 E177', [
        C('Arreglar todos los baños del estadio.'),
        C('Sumar baños para mujeres en el estadio.'),
    ]),
    P(INF, 'Mejorar el ingreso y la salida del estadio', 'E174',
      reason='"De primer nivel" es una valoración, sin obras concretas.'),
    P(INF, 'Mejorar primero lo que ya existe en el estadio', 'E175',
      reason='No dice qué mejoras.'),
    P(INF, 'Palco presidencial para los ídolos', 'E176', [
        C('Destinar el palco presidencial a los ídolos; los dirigentes van a la cancha con su abono.'),
    ]),
    P(INF, 'Nuevo edificio de alto rendimiento en Villa Domínico', 'E073 E116 E117 E118 E179 E034 E081', [
        C('Construir en Villa Domínico un edificio que una al fútbol juvenil con la Reserva y Primera, por etapas.'),
        C('Financiar ese edificio con un sponsor conseguido por Sergio Agüero.'),
        C('Que el fútbol femenino use el centro de alto rendimiento.'),
    ]),
    P(INF, 'Plan general de obras para Villa Domínico', 'E075', [
        C('Presentar un plan general de obras para modernizar el predio de Villa Domínico.'),
    ]),
    P(INF, 'Todo el fútbol en Villa Domínico', 'E182', [
        C('Concentrar todo el fútbol del club en el predio de Villa Domínico.'),
    ]),
    P(INF, 'Reabrir el predio de Wilde a los socios', 'E181', [
        C('Reabrir el predio de Wilde a los socios sin que deban pagarle a terceros por espacios como los quinchos.'),
    ]),
    P(INF, 'Recuperar tierras y propiedades del club', 'E184',
      reason='No dice qué tierras ni propiedades.'),

    # ─── Socios, hinchas y peñas ─────────────────────────────────────────
    P(SOC, 'Rojo Play, la app del club', 'S11 W6 E191 E194', [
        C('Lanzar la app Rojo Play con trámites (pagos, turnos, actividades), beneficios y comunicación del club.'),
    ]),
    P(SOC, 'Independiente Yo Te Sigo: viajes y peñas', 'S12 W7 E193 E196', [
        C('Crear un programa oficial de viajes para socios, hinchas y peñas a partidos de local y visitante.'),
        C('Firmar convenios con hoteles para el programa de viajes.'),
        C('Firmar convenios con empresas de transporte aéreo para el programa de viajes.'),
    ]),
    P(SOC, 'Semana Roja', 'S13 W8 E192 E195', [
        C('Organizar cada año la Semana Roja, un evento de varios días con actividades culturales, deportivas y sociales.'),
    ]),
    P(SOC, 'Moneda Roja', 'S13 W8 E186 E189', [
        C('Implementar la Moneda Roja: créditos y beneficios para socios según asistencia, antigüedad y acompañamiento al equipo.'),
    ]),
    P(SOC, 'Recuperar a los socios borrados del padrón', 'E187 E190', [
        C('Lanzar una moratoria para reincorporar a los socios dados de baja por deuda.'),
        C('Restituir la antigüedad a los socios reincorporados.'),
    ]),
    P(SOC, 'Entrenamientos abiertos antes de cada partido', 'E185 E188', [
        C('Abrir al público (hasta 200 hinchas) el entrenamiento previo a cada partido de local en Villa Domínico.'),
    ]),
    P(SOC, 'Museo gratis para los socios al día', 'E198', [
        C('Dar ingreso libre al museo a los socios con la cuota al día.'),
    ]),
    P(SOC, 'Museo interactivo y moderno', 'E210',
      reason='"Interactivo y moderno" son valoraciones sin contenido concreto.'),
    P(SOC, 'Lugar para las peñas en el estadio', 'E197', [
        C('Asignar a las peñas un lugar propio en el estadio los días de partido.'),
    ]),
    P(SOC, 'Visitar siempre las peñas', 'E199 E200',
      reason='No fija frecuencia ni una forma de verificación.'),
    P(SOC, 'Más lugares y beneficios para las familias', 'E178',
      reason='No dice qué beneficios ni cuántos lugares.'),
    P(SOC, 'Volver a tener público visitante', 'E201',
      reason='Promete "hacer gestiones"; el resultado depende de las autoridades de seguridad.'),
    P(SOC, 'Evitar que haya varias barras', 'E202',
      reason='No describe el acuerdo ni un resultado verificable.'),

    # ─── Educación y comunidad ───────────────────────────────────────────
    P(COM, 'Plan de becas educativas para deportistas', 'S14 W9 E072 E074', [
        C('Otorgar becas parciales o totales a deportistas del club para estudios secundarios, terciarios y universitarios.'),
        C('Firmar convenios con colegios, universidades e institutos para los deportistas del club.'),
    ]),
    P(COM, 'Convenio educativo con la UBA', 'E206 E137 E139 E211', [
        C('Firmar un convenio con la Universidad de Buenos Aires para preparar a los alumnos del colegio para el CBC.'),
    ]),
    P(COM, 'Becas para alumnos de escuelas estatales', 'E204 E207', [
        C('Dar becas a alumnos de escuelas estatales de Avellaneda para usar las instalaciones deportivas y recreativas del club.'),
    ]),
    P(COM, 'Actividades con los clubes de barrio', 'E205', [
        C('Hacer una actividad conjunta por año con cada club de barrio con el que haya acuerdo.'),
    ]),
    P(COM, 'Chicos de los colegios del distrito en el estadio', 'E212', [
        C('Invitar al estadio a alumnos de los colegios del distrito que nunca lo conocieron.'),
    ]),
    P(COM, 'Los ingresos del colegio, para el colegio', 'E209', [
        C('Destinar los ingresos del colegio a su propio crecimiento.'),
    ]),
    P(COM, 'Homenaje a los exjugadores, incluidos los campeones de 2017', 'E208', [
        C('Homenajear a los campeones de la Copa Sudamericana 2017.'),
    ]),
    P(COM, 'Sumar exjugadores a trabajar en el club', 'E213',
      reason='No nombra a nadie ni define funciones.'),
    P(COM, 'Disciplinas amateur a la altura del club', 'E203',
      reason='"A la altura" es una valoración.'),
]
