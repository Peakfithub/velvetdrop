// Velvet Drop site translation (English / Español).
// Translates the site's own wording; supplier content (product names, descriptions, brands,
// supplier category names) and customer messages stay as they are.
// To add a language: add it to LANGS and give it a dictionary like ES below.
(() => {
  const LANGS = {en: 'English', es: 'Español'};

  const ES = {
    // age gate & header
    'Are you 18 or older?': '¿Tienes 18 años o más?',
    'This store sells adult products. You must be of legal age in your location to enter.': 'Esta tienda vende productos para adultos. Debes tener la mayoría de edad legal en tu lugar de residencia para entrar.',
    "Yes, I'm 18+": 'Sí, tengo 18+',
    'No, take me back': 'No, quiero salir',
    'Deals': 'Ofertas', 'Shop all': 'Ver todo', 'Why us': 'Por qué nosotros', 'Track order': 'Rastrear pedido',
    'My account': 'Mi cuenta', 'Bag': 'Bolsa', 'Menu': 'Menú', 'Main menu': 'Menú principal', 'Open cart': 'Abrir bolsa',
    'Shop by category': 'Comprar por categoría', 'Track my order': 'Rastrear mi pedido', 'Help & support chat': 'Ayuda y chat de soporte',
    'Velvet Drop home': 'Inicio de Velvet Drop',
    // hero
    'Treat yourself.': 'Date un gusto.', "We'll keep it between us.": 'Quedará entre nosotros.',
    "Top-brand toys, lubes, lingerie and couples' gear at prices that feel good too. Every order ships in plain, unmarked packaging.": 'Juguetes, lubricantes, lencería y artículos para parejas de las mejores marcas, a precios que también se sienten bien. Todos los pedidos se envían en empaque discreto y sin marcas.',
    "Shop today's deals": 'Ver las ofertas de hoy', 'Browse everything': 'Explorar todo',
    'products in stock': 'productos disponibles', 'top saving today': 'mayor ahorro de hoy', 'free-shipping threshold': 'para envío gratis',
    'no labels.': 'sin etiquetas.', 'no drama.': 'sin dramas.',
    'Plain, unmarked packaging': 'Empaque discreto, sin marcas', 'Secure, private checkout': 'Pago seguro y privado', 'Deals on top brands daily': 'Ofertas diarias en las mejores marcas',
    // deals
    "Today's deals": 'Ofertas de hoy', 'Biggest markdowns in the store, refreshed every time we update the catalog.': 'Los mayores descuentos de la tienda, actualizados cada vez que renovamos el catálogo.',
    'Deal of the day': 'Oferta del día', 'Grab it before midnight': 'Aprovéchala antes de medianoche',
    'hours': 'horas', 'mins': 'min', 'secs': 'seg', 'More steals': 'Más gangas', 'Previous deals': 'Ofertas anteriores', 'Next deals': 'Más ofertas',
    // shop
    'Shop everything': 'Toda la tienda', 'Search products': 'Buscar productos', 'Search toys, lubes, brands…': 'Busca juguetes, lubricantes, marcas…',
    'Sort': 'Ordenar', 'Featured': 'Destacados', 'Biggest discount': 'Mayor descuento', 'Price: low to high': 'Precio: menor a mayor', 'Price: high to low': 'Precio: mayor a menor', 'Name A–Z': 'Nombre A–Z',
    '☰ Categories': '☰ Categorías', 'Categories': 'Categorías', 'Close categories': 'Cerrar categorías', 'All products': 'Todos los productos', 'See all': 'Ver todo',
    'Showing': 'Mostrando', 'clear': 'quitar', 'Show more': 'Ver más', 'Sold out': 'Agotado', 'Out of stock': 'Agotado', 'Add to bag': 'Añadir a la bolsa',
    'No products match that search.': 'Ningún producto coincide con esa búsqueda.',
    'Vibrators': 'Vibradores', 'Dildos & strap-ons': 'Dildos y arneses', 'Anal toys': 'Juguetes anales', 'For her': 'Para ella', 'For him': 'Para él',
    'Bondage & fetish': 'Bondage y fetiche', 'Lingerie & wear': 'Lencería y ropa', 'Couples, games & gifts': 'Parejas, juegos y regalos', 'Lubes & wellness': 'Lubricantes y bienestar', 'More': 'Más',
    'Sample products shown. Import your supplier feed from the footer to load your real catalog.': 'Se muestran productos de ejemplo.',
    'Close': 'Cerrar',
    // newsletter & footer
    'Get 15% off your first order': 'Obtén 15 % de descuento en tu primer pedido', 'Join the list for members-only drops. Unsubscribe anytime.': 'Únete a la lista para recibir lanzamientos exclusivos. Puedes darte de baja cuando quieras.',
    'Unlock 15% off': 'Obtener 15 % de descuento', 'Email': 'Correo electrónico',
    'Thanks! Connect this form to your email platform so subscribers receive their code.': '¡Gracias! Pronto recibirás tu código.',
    'Velvet Drop. For adults 18+ only. All orders ship discreetly.': 'Velvet Drop. Solo para mayores de 18 años. Todos los pedidos se envían con discreción.',
    'Privacy': 'Privacidad', 'Terms': 'Términos', 'Privacy Policy': 'Política de privacidad', 'Terms of Use': 'Términos de uso',
    // bag
    'Your bag': 'Tu bolsa', 'Shopping bag': 'Bolsa de compras', 'Close bag': 'Cerrar bolsa', 'Less': 'Menos',
    'Your bag is empty. The deals are a good place to start.': 'Tu bolsa está vacía. Las ofertas son un buen lugar para empezar.',
    'You unlocked free discreet shipping': '¡Tienes envío discreto gratis!', 'Subtotal': 'Subtotal', 'Checkout': 'Finalizar compra',
    'This is the preview copy. Checkout and accounts work on velvetdrop.us.': 'Esta es una copia de vista previa. El pago y las cuentas funcionan en velvetdrop.us.',
    // account: sign in / register
    'All payments are securely processed by Pinservs LLC.': 'Todos los pagos son procesados de forma segura por Pinservs LLC.',
    "You'll pay on Stripe's secure page. All payments are processed by Pinservs LLC, so that's the name you'll see when you pay. We never see or store your card details.": 'Pagarás en la página segura de Stripe. Todos los pagos son procesados por Pinservs LLC, así que ese es el nombre que verás al pagar. Nunca vemos ni guardamos los datos de tu tarjeta.',
    'Get Discount from Retail Price Online': 'Obtén descuento sobre el precio de venta sugerido en línea',
    "Download our free members' catalog of hand-picked favorites with photos and suggested retail prices. Only registered members can download it. Create your free account, and opt in to our newsletter for members-only deals if you like.": 'Descarga gratis nuestro catálogo para miembros con favoritos seleccionados, fotos y precios de venta sugeridos. Solo los miembros registrados pueden descargarlo. Crea tu cuenta gratis y, si quieres, suscríbete a nuestro boletín con ofertas exclusivas.',
    'Yes, send me the Velvet Drop newsletter with new arrivals and members-only deals. Unsubscribe any time.': 'Sí, envíenme el boletín de Velvet Drop con novedades y ofertas exclusivas para miembros. Puedo cancelar cuando quiera.',
    '📖 Create free account & download catalog': '📖 Crea tu cuenta gratis y descarga el catálogo', 'Already a member? Sign in': '¿Ya eres miembro? Inicia sesión',
    'Download catalog (PDF)': 'Descargar catálogo (PDF)', 'Newsletter': 'Boletín', 'Unsubscribe': 'Cancelar suscripción', 'Subscribe': 'Suscribirme',
    "By creating an account you join the Velvet Drop newsletter for new arrivals and members-only deals. You can unsubscribe any time in your account or from any email.": 'Al crear una cuenta te unes al boletín de Velvet Drop con novedades y ofertas exclusivas para miembros. Puedes cancelar la suscripción cuando quieras desde tu cuenta o desde cualquier correo.',
    'Free catalog': 'Catálogo gratis', 'Members only · Free PDF': 'Solo miembros · PDF gratis',
    'Become a member and get our catalog': 'Hazte miembro y obtén nuestro catálogo',
    'Our hand-picked favorites in one beautiful PDF, with photos, descriptions and suggested retail prices. Then': 'Nuestros favoritos seleccionados en un PDF, con fotos, descripciones y precios de venta sugeridos. Después,',
    'get discount from retail price online': 'obtén descuento sobre el precio sugerido en línea',
    '100 favorites across every category, with prices updated daily': '100 favoritos de todas las categorías, con precios actualizados a diario',
    'Free to join in 30 seconds, download right away on any device': 'Únete gratis en 30 segundos y descárgalo al instante en cualquier dispositivo',
    'Track orders, save 🔥 Favorite fire picks and chat with our team': 'Rastrea pedidos, guarda tus 🔥 Favorite fire y chatea con nuestro equipo',
    'Optional newsletter with members-only deals': 'Boletín opcional con ofertas exclusivas para miembros',
    '📖 Become a member & download': '📖 Hazte miembro y descarga', 'PDF · 29 pages · Adults 18+ only · We never share your email.': 'PDF · 29 páginas · Solo mayores de 18 · Nunca compartimos tu correo.',
    // password reset
    'Forgot password?': '¿Olvidaste tu contraseña?', 'Forgot your password?': '¿Olvidaste tu contraseña?',
    "Enter the email you use for Velvet Drop and we'll send you a link to choose a new password.": 'Ingresa el correo que usas en Velvet Drop y te enviaremos un enlace para elegir una nueva contraseña.',
    'Send reset link': 'Enviar enlace', 'Back to sign in': 'Volver a iniciar sesión', 'Check your email': 'Revisa tu correo',
    "If an account exists for that email, we've sent a link to reset your password. It expires in 1 hour.": 'Si existe una cuenta con ese correo, te enviamos un enlace para restablecer tu contraseña. Vence en 1 hora.',
    "Don't see it? Check your spam or junk folder, or": '¿No lo ves? Revisa tu carpeta de spam o correo no deseado, o', 'try again': 'inténtalo de nuevo',
    'Choose a new password': 'Elige una nueva contraseña', 'New password': 'Nueva contraseña', 'Confirm new password': 'Confirma la nueva contraseña',
    'Save new password': 'Guardar nueva contraseña', 'Reset password': 'Restablecer contraseña',
    'This reset link has expired or was already used. Request a new one below.': 'Este enlace venció o ya se usó. Solicita uno nuevo abajo.',
    "The two passwords don't match.": 'Las contraseñas no coinciden.',
    "Your password has been updated and you're signed in.": 'Tu contraseña se actualizó y ya iniciaste sesión.',
    'Shop': 'Tienda', 'Sign in': 'Iniciar sesión', 'Sign out': 'Cerrar sesión', 'Welcome back': 'Bienvenido de nuevo',
    'Sign in to see your orders, tracking and support messages.': 'Inicia sesión para ver tus pedidos, el rastreo y los mensajes de soporte.',
    'Create account': 'Crear cuenta', 'Create an account': 'Crea una cuenta', 'Create your account': 'Crea tu cuenta',
    'Track your orders and chat with our team, all in one private place.': 'Rastrea tus pedidos y chatea con nuestro equipo, todo en un lugar privado.',
    'New here?': '¿Eres nuevo?', 'Already have an account?': '¿Ya tienes una cuenta?', 'Name': 'Nombre', 'Password': 'Contraseña',
    'I am 18 or older and agree to the': 'Tengo 18 años o más y acepto los', 'and': 'y',
    'Email or password is incorrect.': 'El correo o la contraseña son incorrectos.', 'Too many attempts. Wait 15 minutes and try again.': 'Demasiados intentos. Espera 15 minutos e inténtalo de nuevo.',
    'Enter a valid email address.': 'Escribe un correo electrónico válido.', 'Use a password of at least 8 characters.': 'Usa una contraseña de al menos 8 caracteres.',
    'You must confirm you are 18 or older.': 'Debes confirmar que tienes 18 años o más.', 'An account with that email already exists. Sign in instead.': 'Ya existe una cuenta con ese correo. Inicia sesión.',
    'Welcome to Velvet Drop! Your account is ready.': '¡Bienvenido a Velvet Drop! Tu cuenta está lista.',
    'Your session expired. Go back, refresh the page and try again.': 'Tu sesión expiró. Regresa, actualiza la página e inténtalo de nuevo.',
    // account: dashboard
    'Hi': 'Hola', 'Your orders, tracking and support, all in one private place.': 'Tus pedidos, rastreo y soporte, todo en un lugar privado.',
    'Account sections': 'Secciones de la cuenta', 'My orders': 'Mis pedidos', 'Track my orders': 'Rastrear mis pedidos', 'Support chat': 'Chat de soporte', 'Account': 'Cuenta',
    'No orders yet.': 'Aún no tienes pedidos.', 'Ordered': 'Pedido', 'Packing': 'Preparando', 'Shipped': 'Enviado', 'Delivered': 'Entregado',
    'Awaiting payment': 'Pendiente de pago', 'Processing': 'En preparación', 'Cancelled': 'Cancelado',
    'See tracking': 'Ver rastreo', 'Shipping': 'Envío', 'Free': 'Gratis', 'Total': 'Total', 'Discreet shipping': 'Envío discreto',
    "This order hasn't been paid yet.": 'Este pedido aún no se ha pagado.', 'Pay now': 'Pagar ahora',
    "We've received your order. You'll get a tracking number as soon as it ships.": 'Recibimos tu pedido. Recibirás un número de rastreo en cuanto se envíe.',
    "Paid. We're packing your order now; your tracking number will appear when it ships.": 'Pagado. Estamos preparando tu pedido; tu número de rastreo aparecerá cuando se envíe.',
    'You have no shipped orders yet. Tracking numbers appear here as soon as an order is on its way.': 'Aún no tienes pedidos enviados. Los números de rastreo aparecen aquí en cuanto un pedido va en camino.',
    'See my orders': 'Ver mis pedidos', 'Not shipped yet': 'Aún no enviado', 'Tracking appears here when it ships': 'El rastreo aparecerá aquí cuando se envíe',
    'Copy number': 'Copiar número', 'Copied': 'Copiado', 'Number selected': 'Número seleccionado',
    'Questions about a delivery?': '¿Preguntas sobre una entrega?', 'Message our team': 'Escribe a nuestro equipo',
    'Questions about an order or a product? Send us a message and our team will reply here.': '¿Preguntas sobre un pedido o un producto? Envíanos un mensaje y nuestro equipo te responderá aquí.',
    'Type a message…': 'Escribe un mensaje…', 'Message': 'Mensaje', 'Send': 'Enviar', 'You': 'Tú', 'Velvet Drop support': 'Soporte de Velvet Drop',
    'Current password': 'Contraseña actual', 'New password': 'Nueva contraseña', 'Change password': 'Cambiar contraseña', 'Password updated.': 'Contraseña actualizada.',
    'Current password is incorrect.': 'La contraseña actual es incorrecta.', 'Use a new password of at least 8 characters.': 'Usa una nueva contraseña de al menos 8 caracteres.',
    'The payment page could not be opened. Please try again in a minute, or message us below.': 'No se pudo abrir la página de pago. Inténtalo de nuevo en un minuto o escríbenos.',
    // checkout
    'Shipping address': 'Dirección de envío', 'Every order ships in plain packaging with no product names on the outside.': 'Todos los pedidos se envían en empaque discreto, sin nombres de productos por fuera.',
    'Full name': 'Nombre completo', 'Address': 'Dirección', 'Apartment, suite (optional)': 'Apartamento, suite (opcional)', 'City': 'Ciudad', 'State': 'Estado',
    'ZIP': 'Código postal', 'Country': 'País', 'Phone (optional)': 'Teléfono (opcional)', 'Place order': 'Realizar pedido', 'Continue to secure payment': 'Continuar al pago seguro',
    'By placing your order you agree to our': 'Al realizar tu pedido aceptas nuestros', ', including the': ', incluida la', 'returns policy': 'política de devoluciones',
    "Payment isn't taken online yet. After you place your order, we'll message you in your account with how to pay.": 'Por ahora no cobramos en línea. Después de realizar tu pedido, te escribiremos en tu cuenta para indicarte cómo pagar.',
    "You'll pay on Stripe's secure page. We never see or store your card details.": 'Pagarás en la página segura de Stripe. Nunca vemos ni guardamos los datos de tu tarjeta.',
    'Your bag is empty.': 'Tu bolsa está vacía.', 'Keep shopping': 'Seguir comprando',
    'Your bag is empty, or its items are no longer available.': 'Tu bolsa está vacía o sus productos ya no están disponibles.',
    'Please fill in your full shipping address.': 'Completa tu dirección de envío.',
    'Order received': 'Pedido recibido', "Thank you, you're all set": '¡Gracias, todo listo!', 'Go to my account': 'Ir a mi cuenta',
    // legal pages header/footer
    'Contact support': 'Contactar a soporte',
    'Shipping & returns': 'Envíos y devoluciones', 'Shipping & Returns': 'Envíos y devoluciones', 'Contact': 'Contacto', 'Contact Us': 'Contáctanos',
    // product & category pages
    'View full product page': 'Ver la página completa del producto', 'Description': 'Descripción', 'You may also like': 'También te puede gustar',
    'Free shipping on orders over $49': 'Envío gratis en pedidos de más de $49', 'discount and free shipping already applied.': 'descuento y envío gratis ya aplicados.',
    'Home': 'Inicio', 'Breadcrumb': 'Ruta de navegación', 'Sold out': 'Agotado',
    // Free shipping deals
    'Free shipping': 'Envío gratis', 'Free shipping deals': 'Ofertas con envío gratis', 'Free shipping deal:': 'Oferta con envío gratis:',
    'Free discreet shipping': 'Envío discreto gratis', 'Big order bonus': 'Bono por pedido grande', 'Big order bonus:': 'Bono por pedido grande:',
    'All deals': 'Todas las ofertas', 'Show more free shipping deals': 'Ver más ofertas con envío gratis', 'Show more bundles': 'Ver más paquetes', 'All bundles': 'Todos los paquetes',
    // Bundles
    'Bundles': 'Paquetes', 'Ready-made bundles': 'Paquetes listos', 'Bundle & save': 'Arma tu paquete y ahorra', 'Bundle & save:': 'Arma tu paquete y ahorra:',
    'Add bundle to bag': 'Añadir paquete a la bolsa', 'Together': 'Juntos',
    "Beginner's bundle": 'Paquete para principiantes', 'Couples night': 'Noche en pareja', 'Her pleasure kit': 'Kit de placer para ella', 'His pleasure kit': 'Kit de placer para él', 'Anal starter': 'Inicio anal',
    'A gentle first vibe, a water-based lube and a toy cleaner.': 'Un primer vibrador suave, un lubricante a base de agua y un limpiador de juguetes.',
    'Something to share, a massage oil or candle, and a blindfold.': 'Algo para compartir, un aceite o vela de masaje y un antifaz.',
    'A wand or rabbit favorite, water-based lube and toy cleaner.': 'Un favorito tipo varita o conejito, lubricante a base de agua y limpiador de juguetes.',
    'A stroker, a lube and a ring.': 'Un masturbador, un lubricante y un anillo.',
    'A beginner plug, anal lube and a gentle cleanser.': 'Un plug para principiantes, lubricante anal y un limpiador suave.',
    'Add 1 more different product to save': 'Añade 1 producto diferente más para ahorrar',
    // Favorite fire
    'Favorite fire': 'Favoritos en fuego', '🔥 Favorite fire': '🔥 Favoritos en fuego', ' Favorite fire': ' Favoritos en fuego',
    'Add to Favorite fire': 'Añadir a Favoritos en fuego', 'In your Favorite fire': 'En tus Favoritos en fuego',
    'No favorites yet. Tap the 🔥 on any product to save it here.': 'Aún no tienes favoritos. Toca el 🔥 en cualquier producto para guardarlo aquí.',
    'Products you saved with the 🔥 button. Tap 🔥 on any product in the store to add it here.': 'Productos que guardaste con el botón 🔥. Toca 🔥 en cualquier producto de la tienda para añadirlo aquí.',
    'Browse the store': 'Explorar la tienda', 'Shop it': 'Comprar', 'Remove': 'Quitar',
    '© 2026 Velvet Drop. For adults 18+ only.': '© 2026 Velvet Drop. Solo para mayores de 18 años.',
    'This document is provided in English. Your browser can translate it into your language.': 'Este documento está en inglés. Tu navegador puede traducirlo a tu idioma.',
  };

  const MONTHS = {Jan: 'ene', Feb: 'feb', Mar: 'mar', Apr: 'abr', May: 'may', Jun: 'jun', Jul: 'jul', Aug: 'ago', Sep: 'sept', Oct: 'oct', Nov: 'nov', Dec: 'dic'};
  const esDate = d => d.replace(/\b(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec) (\d{1,2}), (\d{4})/g, (m, mo, dd, yy) => `${dd} ${MONTHS[mo]} ${yy}`);
  const tES = s => ES[s];
  const ES_PATTERNS = [
    [/^(\d+) products\. Every order ships discreetly in plain packaging\.$/, (m, a) => `${a} productos. Todos los pedidos se envían con discreción en empaque sin marcas.`],
    [/^(\d+) products in (.+)\. Discreet shipping and secure checkout\.$/, (m, a, b) => `${a} productos en ${b}. Envío discreto y pago seguro.`],
    [/^(\d+) deals$/, (m, a) => `${a} ofertas`],
    [/^(\d+)% off and free shipping, already applied\.$/, (m, a) => `${a} % de descuento y envío gratis, ya aplicados.`],
    [/^Spend (\$[\d,.]+) more for an extra$/, (m, a) => `Gasta ${a} más y obtén un`],
    [/^Free discreet shipping on orders over (\$[\d,.]+) · Orders (\$[\d,.]+)\+ get an extra (\d+)% off$/, (m, a, b, c) => `Envío discreto gratis en pedidos de más de ${a} · Pedidos de ${b} o más obtienen ${c} % de descuento adicional`],
    [/^(Bundle & save \+ Big order bonus|Big order bonus) \((\d+)% off\)$/, (m, a, b) => `${a.startsWith('Bundle') ? 'Paquete + bono por pedido grande' : 'Bono por pedido grande'} (${b} % de descuento)`],
    [/^Premium picks at (\d+)% off, shipped free in plain packaging\. Spend (\$[\d,.]+) or more on anything else and get an extra (\d+)% off too\.$/, (m, a, b, c) => `Selección premium con ${a} % de descuento y envío gratis en empaque discreto. Gasta ${b} o más en otros productos y obtén ${c} % de descuento adicional.`],
    [/^Add (\d+) more different products to save$/, (m, a) => `Añade ${a} productos diferentes más para ahorrar`],
    [/^Bundle & save \((\d+)% off\)$/, (m, a) => `Ahorro por paquete (${a} % de descuento)`],
    [/^(\d+)% off$/, (m, a) => `${a} % de descuento`],
    [/^Pairs well together\. Get (\d+)% off when your bag has 3 or more different products\.$/, (m, a) => `Combinan bien. Obtén ${a} % de descuento cuando tu bolsa tenga 3 o más productos diferentes.`],
    [/^Hand-matched sets that save you$/, () => 'Sets combinados a mano que te ahorran un'],
    [/^% off\. Or build your own: any 3 different products save 10%, and 5 or more save 15%\.$/, () => ' % de descuento. O arma el tuyo: 3 productos diferentes ahorran 10 %, y 5 o más ahorran 15 %.'],
    [/^Bundle savings \(included\)$/, () => 'Ahorro por paquete (incluido)'],
    [/^([\d,]+) products across ([\d,]+) categories\.$/, (m, a, b) => `${a} productos en ${b} categorías.`],
    [/^Add (.+) to bag$/, (m, a) => `Añadir ${a} a la bolsa`],
    [/^Deal of the day · (\d+)% off$/, (m, a) => `Oferta del día · ${a} % de descuento`],
    [/^Free discreet shipping on orders over (\$[\d,.]+) · New here\? Take 15% off your first order$/, (m, a) => `Envío discreto gratis en pedidos de más de ${a} · ¿Eres nuevo? Obtén 15 % de descuento en tu primer pedido`],
    [/^Free shipping over (\$[\d,.]+)$/, (m, a) => `Envío gratis desde ${a}`],
    [/^You're (\$[\d,.]+) away from free shipping$/, (m, a) => `Te faltan ${a} para el envío gratis`],
    [/^Hi, (.+)$/, (m, a) => `Hola, ${a}`],
    [/^Order ([A-Z]{2}-[\w-]+)$/, (m, a) => `Pedido ${a}`],
    [/^Placed (.+) · (\$[\d,.]+)$/, (m, a, b) => `Realizado el ${esDate(a)} · ${b}`],
    [/^Shipped (.+) · Plain, unmarked package$/, (m, a) => `Enviado el ${esDate(a)} · Paquete discreto, sin marcas`],
    [/^Plain, unmarked package$/, () => 'Paquete discreto, sin marcas'],
    [/^Track package on (.+)$/, (m, a) => `Rastrear paquete en ${a}`],
    [/^(USPS|UPS|FedEx|DHL|Other|Carrier) tracking number$/, (m, a) => `Número de rastreo de ${a === 'Carrier' ? 'la paquetería' : a}`],
    [/^(You|Velvet Drop support) · (.+)$/, (m, a, b) => `${tES(a)} · ${b}`],
    [/^© (\d{4}) Velvet Drop · Adults 18\+ only ·?$/, (m, a) => `© ${a} Velvet Drop · Solo mayores de 18 años ·`],
    [/^Thanks! Your order (.+) is in\.(.*)$/s, (m, a) => `¡Gracias! Recibimos tu pedido ${a}. Te escribiremos en tu cuenta sobre el pago, y tu número de rastreo aparecerá en tu cuenta en cuanto se envíe.`],
    [/^Payment received for order (.+)\. It ships(.*)$/s, (m, a) => `Recibimos el pago del pedido ${a}. Se envía en empaque discreto, y tu número de rastreo aparecerá en tu cuenta en cuanto vaya en camino.`],
    [/^Your order (.+) is saved, but the payment page couldn't open\. Use Pay now below to try again\.$/, (m, a) => `Tu pedido ${a} está guardado, pero no se pudo abrir la página de pago. Usa «Pagar ahora» para intentarlo de nuevo.`],
  ];
  const DICTS = {es: [ES, ES_PATTERNS]};

  // ---------- engine ----------
  let lang = 'en';
  try { lang = localStorage.getItem('vdlang') || ''; } catch (e) {}
  if (!LANGS[lang]) lang = (navigator.languages || [navigator.language || 'en']).some(l => /^es\b/i.test(l)) ? 'es' : 'en';

  const SKIP = 'script,style,textarea,input,[data-nt],.nm,.br,.desc,.msg,#log,code,.lang-opt';
  const ATTRS = ['placeholder', 'aria-label', 'title'];
  const orig = new WeakMap();      // text node -> English text
  const mine = new WeakMap();      // text node -> value we last wrote
  const origAttr = new WeakMap();  // element -> {attr: English}

  function tr(s) {
    if (lang === 'en') return s;
    const [dict, pats] = DICTS[lang];
    const core = s.trim(); if (!core) return s;
    let out = dict[core];
    if (out === undefined) for (const [re, fn] of pats) { const m = core.match(re); if (m) { out = fn(...m); break; } }
    return out === undefined ? s : s.replace(core, out);
  }
  window.vdT = s => tr(s);

  function doText(n) {
    const p = n.parentElement; if (!p || p.closest(SKIP)) return;
    if (!/[A-Za-z]/.test(n.nodeValue) && !orig.has(n)) return;
    if (!orig.has(n)) orig.set(n, n.nodeValue);
    const want = tr(orig.get(n));
    if (n.nodeValue !== want) { mine.set(n, want); n.nodeValue = want; }
  }
  const SKIP_ATTR = SKIP.replace('textarea,input,', '');
  function doEl(el) {
    if (el.closest && el.closest(SKIP_ATTR)) return;
    for (const a of ATTRS) if (el.hasAttribute && el.hasAttribute(a)) {
      const o = origAttr.get(el) || {}; if (!(a in o)) { o[a] = el.getAttribute(a); origAttr.set(el, o); }
      const want = tr(o[a]); if (el.getAttribute(a) !== want) el.setAttribute(a, want);
    }
  }
  function walk(root) {
    if (root.nodeType === 3) return doText(root);
    if (root.nodeType !== 1) return;
    doEl(root);
    const w = document.createTreeWalker(root, NodeFilter.SHOW_TEXT | NodeFilter.SHOW_ELEMENT);
    let n; while ((n = w.nextNode())) n.nodeType === 3 ? doText(n) : doEl(n);
  }
  const mo = new MutationObserver(list => {
    for (const m of list) {
      if (m.type === 'characterData') { if (mine.get(m.target) === m.target.nodeValue) continue; orig.delete(m.target); doText(m.target); }
      else m.addedNodes.forEach(walk);
    }
  });

  function apply() {
    document.documentElement.lang = lang;
    walk(document.body);
    document.querySelectorAll('.lang-opt').forEach(b => b.setAttribute('aria-pressed', b.dataset.lang === lang));
  }
  function setLang(l) {
    if (!LANGS[l]) return; lang = l;
    try { localStorage.setItem('vdlang', l); } catch (e) {}
    document.cookie = 'vdlang=' + l + ';path=/;max-age=31536000;samesite=lax';
    apply();
  }
  window.vdSetLang = setLang;

  // language switch buttons: any element with class lang-switch gets "English | Español"
  function addSwitches() {
    document.querySelectorAll('.lang-switch').forEach(box => {
      if (box.childElementCount) return;
      box.innerHTML = Object.entries(LANGS).map(([k, v]) => `<button type="button" class="lang-opt" data-lang="${k}" lang="${k}" aria-pressed="${k === lang}">${v}</button>`).join('');
    });
  }
  document.addEventListener('click', e => { const b = e.target.closest('.lang-opt'); if (b) { e.preventDefault(); setLang(b.dataset.lang); } });

  const start = () => { addSwitches(); apply(); mo.observe(document.body, {childList: true, subtree: true, characterData: true}); };
  document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', start) : start();
})();
