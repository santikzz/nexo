<?php

namespace Database\Seeders;

use App\Models\FormTemplate;
use App\Support\FormSchema;
use Illuminate\Database\Seeder;

// safe to run again: a template that already exists keeps the team's changes
class FormTemplateSeeder extends Seeder
{
    private int $number = 0;

    public function run(): void
    {
        FormTemplate::firstOrCreate(['name' => 'Primer cliente: página web'], [
            'title' => 'Diseñemos tu próxima página web 🚀',
            'description' => "¡Hola! Queremos conocer tu negocio, tu identidad y tus objetivos para crear una página web que realmente te represente.\n\n"
                ."Este formulario nos ayudará a definir el diseño, la experiencia de usuario y las funcionalidades de tu sitio.\n\n"
                ."No necesitás conocimientos técnicos ni de diseño. Respondé con total libertad y, si todavía no tenés algo definido, podemos ayudarte a descubrirlo.\n\n"
                .'⏱️ Tiempo estimado: 10 a 15 minutos.',
            'success_message' => "¡Muchas gracias por completar el formulario! 🚀\n\n"
                ."Vamos a analizar tus respuestas, referencias y necesidades para preparar una propuesta personalizada que refleje la identidad y los objetivos de tu marca.\n\n"
                .'Nos pondremos en contacto con vos para avanzar con las siguientes etapas del proyecto.',
            'sections' => FormSchema::normalize($this->landingSections()),
        ]);
    }

    private function landingSections(): array
    {
        return [
            $this->section('Conozcamos tu negocio', [
                $this->question('short', 'Nombre y apellido', required: true),
                $this->question('email', 'Correo electrónico', required: true),
                $this->question('short', '¿Cómo se llama tu marca, empresa o proyecto?', 'Escribilo exactamente como te gustaría que aparezca en la web.', required: true),
                $this->question('long', '¿A qué se dedica tu negocio?', 'Contanos qué hacés, qué productos o servicios ofrecés y dónde trabajás.', required: true),
                $this->question('long', '¿Quién es tu cliente ideal?', 'Edad, ubicación, intereses, necesidades, problemas que busca resolver, etc.', required: true),
                $this->question('long', '¿Qué te diferencia de tu competencia?', '¿Por qué alguien debería elegirte?'),
                $this->question('single', '¿Cuál es el objetivo principal de tu página web?', required: true, extra: $this->options([
                    'Conseguir nuevos clientes', 'Vender productos online', 'Conseguir consultas por WhatsApp', 'Mostrar mis servicios',
                    'Fortalecer mi presencia digital', 'Mostrar mi portfolio', 'Recibir reservas o turnos', 'Posicionarme en Google', 'Construir una marca personal',
                ], other: true)),
                $this->question('short', '¿Qué acción te gustaría que realice una persona al ingresar a tu web?'),
                $this->question('long', '¿Qué resultados te gustaría conseguir con tu página web?'),
            ]),
            $this->section('Personalidad de tu marca', [
                $this->question('multiple', '¿Cómo te gustaría que las personas perciban tu marca?', extra: [...$this->options([
                    'Profesional', 'Creativa', 'Elegante', 'Cercana', 'Divertida', 'Sofisticada', 'Innovadora', 'Moderna', 'Exclusiva', 'Confiable', 'Ambiciosa',
                    'Auténtica', 'Disruptiva', 'Artística', 'Minimalista', 'Tecnológica', 'Artesanal', 'Juvenil', 'Lujosa', 'Tradicional', 'Natural', 'Atrevida',
                ], other: true), 'max' => 5]),
                $this->question('grid', '¿Cómo definirías la personalidad de tu marca?', 'Marcá del 1 al 5 según qué extremo te represente más. El 3 representa un equilibrio entre ambos.', extra: ['rows' => [
                    ['left' => 'Minimalista', 'right' => 'Maximalista'],
                    ['left' => 'Seria', 'right' => 'Divertida'],
                    ['left' => 'Elegante', 'right' => 'Rebelde'],
                    ['left' => 'Corporativa', 'right' => 'Artística'],
                    ['left' => 'Clásica', 'right' => 'Futurista'],
                    ['left' => 'Sobria', 'right' => 'Colorida'],
                    ['left' => 'Madura', 'right' => 'Juvenil'],
                    ['left' => 'Formal', 'right' => 'Cercana'],
                    ['left' => 'Tradicional', 'right' => 'Innovadora'],
                    ['left' => 'Sencilla', 'right' => 'Sofisticada'],
                    ['left' => 'Discreta', 'right' => 'Llamativa'],
                    ['left' => 'Natural', 'right' => 'Tecnológica'],
                ]]),
                $this->question('multiple', '¿Qué emociones querés generar cuando alguien visite tu página?', extra: $this->options([
                    'Confianza', 'Tranquilidad', 'Curiosidad', 'Inspiración', 'Entusiasmo', 'Sorpresa', 'Exclusividad', 'Seguridad', 'Diversión', 'Cercanía', 'Admiración',
                ], other: true)),
                $this->question('long', '¿Qué cosas jamás te gustaría que transmitiera tu marca?', 'Por ejemplo, aburrimiento, desconfianza, informalidad o falta de profesionalismo.'),
                $this->question('long', 'Si tu marca fuera un lugar físico, ¿cómo sería?', "Imaginá su iluminación, decoración, muebles, colores, objetos y ambiente.\nPodría ser una cafetería acogedora, una oficina moderna, un hotel de lujo, un estudio creativo o un laboratorio tecnológico."),
                $this->question('multiple', '¿Cómo te gustaría comunicarte con tus clientes?', extra: $this->options([
                    'Profesional y formal', 'Cercano y amigable', 'Divertido y espontáneo', 'Técnico y especializado', 'Inspirador y emocional', 'Directo y comercial', 'Elegante y sofisticado',
                ], other: true)),
            ]),
            $this->section('Identidad visual', [
                $this->question('single', '¿Contás con una identidad visual definida?', extra: $this->options([
                    'Sí, tengo un manual de marca completo', 'Tengo logotipo y colores definidos', 'Solamente tengo un logotipo',
                    'Tengo algunas ideas, pero nada definido', 'Necesito crear mi identidad desde cero', 'Quiero renovar mi identidad actual',
                ])),
                $this->question('long', '¿Qué colores te gustan?', 'Podés mencionar colores, combinaciones o códigos HEX.'),
                $this->question('short', '¿Qué colores preferís evitar?'),
                $this->question('multiple', '¿Qué estilos visuales te llaman la atención?', extra: $this->options([
                    'Minimalista', 'Moderno', 'Elegante', 'Editorial, estilo revista', 'Lujo o premium', 'Futurista', 'Tecnológico', 'Retro', 'Vintage', 'Industrial',
                    'Natural y orgánico', 'Artístico', 'Corporativo', 'Colorido y divertido', 'Estilo Pinterest', 'Experimental', 'Estética oscura', 'Estética clara',
                    'No estoy seguro, prefiero recibir propuestas',
                ], other: true)),
                $this->question('long', '¿Qué elementos visuales representan a tu marca?', 'Pueden ser objetos, animales, flores, símbolos, materiales, formas geométricas, herramientas, elementos relacionados con tu profesión, etc.'),
                $this->question('multiple', '¿Qué tipo de recursos visuales te gustaría incorporar?', extra: $this->options([
                    'Fotografías profesionales', 'Fotografías del equipo', 'Fotografías de productos', 'Ilustraciones', 'Objetos 3D', 'Animaciones', 'Videos',
                    'Iconografía personalizada', 'Texturas', 'Elementos dibujados a mano', 'Tipografías grandes y protagonistas', 'Fondos interactivos',
                    'Personajes o mascotas', 'Prefiero que el equipo creativo lo defina',
                ])),
                $this->question('single', '¿Preferís una página con fondo claro u oscuro?', extra: $this->options([
                    'Claro', 'Oscuro', 'Combinación de ambos', 'Que el usuario pueda elegir', 'Indiferente',
                ])),
            ]),
            $this->section('Inspiración y referencias', [
                $this->question('long', 'Compartí páginas web que te gusten visualmente.', 'Idealmente, entre 3 y 5 enlaces. Pueden pertenecer a cualquier rubro.'),
                $this->question('long', '¿Qué te gusta específicamente de esas páginas?', 'Los colores, las animaciones, la organización, las fotografías, las tipografías, la forma de presentar los productos, etc.'),
                $this->question('long', '¿Hay alguna página web que no te guste? ¿Por qué?'),
                $this->question('long', '¿Qué marcas admirás visualmente?', 'Pueden ser marcas internacionales, emprendimientos, creadores de contenido o empresas de otros sectores.'),
                $this->question('long', '¿Tenés alguna referencia adicional?', 'Podés compartir tableros de Pinterest, publicaciones de Instagram, Behance, Dribbble o carpetas de inspiración.'),
                $this->question('long', '¿Quiénes son tus principales competidores?', 'Compartí sus nombres, páginas web o redes sociales.'),
            ]),
            $this->section('Experiencia web', [
                $this->question('multiple', '¿Qué imaginás que debería aparecer al ingresar a tu página?', extra: $this->options([
                    'Una fotografía de la empresa', 'Una fotografía personal', 'Una fotografía del producto', 'Un video de fondo', 'Una animación', 'Una experiencia 3D',
                    'Una frase impactante', 'Una presentación de servicios', 'Un producto destacado', 'Una ilustración personalizada',
                    'Una combinación de varios elementos', 'Prefiero recibir una propuesta creativa',
                ])),
                $this->question('single', '¿Qué nivel de animaciones te gustaría?', extra: $this->options([
                    'Sutil y elegante. Transiciones suaves y movimientos discretos.',
                    'Interactivo. Elementos que reaccionan al mouse, al desplazamiento y a los clics.',
                    'Inmersivo. Animaciones avanzadas, experiencias 3D e interacciones originales.',
                    'Estático. Priorizar una experiencia sencilla.',
                    'Prefiero recibir una recomendación.',
                ])),
                $this->question('scale', '¿Qué importancia tiene para vos que la web sorprenda visualmente?', extra: [
                    'min_label' => 'Prefiero algo sencillo y funcional', 'max_label' => 'Quiero una experiencia memorable y original',
                ]),
                $this->question('long', 'Si pudieras incorporar cualquier experiencia creativa a tu página, ¿qué te gustaría?', 'Podés imaginar cualquier idea, aunque todavía no sepas si es técnicamente posible.'),
            ]),
            $this->section('Contenido y funcionalidades', [
                $this->question('multiple', '¿Qué secciones necesitás?', extra: $this->options([
                    'Inicio', 'Sobre nosotros', 'Historia', 'Equipo', 'Servicios', 'Productos', 'Catálogo', 'Portfolio', 'Proyectos', 'Casos de éxito', 'Testimonios',
                    'Galería de imágenes', 'Preguntas frecuentes', 'Blog', 'Novedades', 'Precios y planes', 'Ubicación', 'Contacto', 'Trabajá con nosotros',
                ], other: true)),
                $this->question('multiple', '¿Qué funcionalidades necesitás?', extra: $this->options([
                    'Formulario de contacto', 'Botón de WhatsApp', 'Integración con redes sociales', 'Google Maps', 'Reservas y turnos', 'Tienda online', 'Carrito de compras',
                    'Pagos online', 'Calculadora de presupuestos', 'Registro e inicio de sesión', 'Panel de administración', 'Buscador', 'Filtros de productos',
                    'Descarga de archivos', 'Newsletter', 'Chatbot con inteligencia artificial', 'Integraciones con otros sistemas',
                ], other: true)),
                $this->question('single', '¿Necesitás poder modificar el contenido de tu web?', extra: $this->options([
                    'Sí, quiero administrar todo el contenido', 'Solamente productos o servicios', 'Solamente noticias y artículos',
                    'Prefiero delegar las modificaciones', 'No necesito modificarla', 'No estoy seguro',
                ])),
                $this->question('multiple', '¿En qué idiomas debería estar disponible?', extra: $this->options([
                    'Español', 'Inglés', 'Portugués', 'Francés', 'Italiano',
                ], other: true)),
                $this->question('long', '¿Qué información considerás imprescindible mostrar?'),
                $this->question('long', '¿Tenés estadísticas, logros, premios o testimonios que podamos destacar?', 'Por ejemplo, años de experiencia, cantidad de clientes, proyectos realizados o certificaciones.'),
                $this->question('long', '¿Cómo debería funcionar el proceso principal de tu página?', 'Por ejemplo, el cliente selecciona un servicio, elige una fecha, realiza una reserva y recibe una confirmación por correo.'),
            ]),
            $this->section('Materiales y posicionamiento', [
                $this->question('multiple', '¿Con qué materiales contás actualmente?', extra: $this->options([
                    'Logotipo', 'Manual de marca', 'Fotografías profesionales', 'Fotografías propias', 'Videos', 'Textos', 'Catálogo de productos', 'Listado de precios',
                    'Testimonios', 'Ilustraciones', 'Modelos 3D', 'Todavía no tengo materiales',
                ])),
                $this->question('long', 'Compartí un enlace a tus materiales.', 'Podés compartir una carpeta de Google Drive con permisos de lectura.'),
                $this->question('short', '¿Tenés una página web actualmente?'),
                $this->question('long', '¿Qué mejorarías de tu página web actual?'),
                $this->question('long', 'Compartí los enlaces de tus redes sociales.'),
                $this->question('long', '¿Qué datos de contacto querés mostrar públicamente?', 'Teléfono, WhatsApp, correo electrónico, dirección, horarios de atención, etc.'),
                $this->question('long', '¿En qué ciudades, provincias o países te interesa conseguir clientes?'),
                $this->question('long', '¿Qué buscaría una persona en Google para encontrar tu negocio?', 'Por ejemplo, «arquitecto en Tandil», «excursiones en Bariloche» o «estudio contable en Buenos Aires».'),
            ]),
            $this->section('Organización del proyecto', [
                $this->question('single', '¿Contás con dominio y hosting?', extra: $this->options([
                    'Tengo ambos', 'Solamente tengo dominio', 'Solamente tengo hosting', 'No tengo ninguno', 'No sé qué son o necesito asesoramiento',
                ])),
                $this->question('date', '¿Tenés alguna fecha estimada de lanzamiento?'),
                $this->question('short', '¿Cuál es tu presupuesto estimado para este proyecto?'),
                $this->question('long', '¿Hay algo más que te gustaría contarnos?', 'Cualquier idea, expectativa, requisito o detalle que consideres importante para desarrollar tu página web.'),
            ]),
        ];
    }

    private function section(string $title, array $questions): array
    {
        return ['title' => $title, 'questions' => $questions];
    }

    private function question(string $type, string $label, ?string $help = null, bool $required = false, array $extra = []): array
    {
        return ['id' => 'q'.++$this->number, 'type' => $type, 'label' => $label, 'help' => $help, 'required' => $required, ...$extra];
    }

    private function options(array $options, bool $other = false): array
    {
        return ['options' => $options, 'allow_other' => $other];
    }
}
