<?php
if (!defined('ABSPATH')) exit;

/* =========================
   RUOLI
========================= */
function utente_autorizzato() {
    if (!is_user_logged_in()) return false;

    $user = wp_get_current_user();

    if(in_array('administrator', $user->roles)) return true;

    if(in_array('editor', $user->roles)){
        $presidente = get_field('field_69ee7db3e3b55', 'user_'.$user->ID);
        if($presidente === 'SI' || $presidente === 1 || $presidente === true){
            return true;
        }
    }

    return false;
}

/* =========================
   SAVE TITOLO ABILITATIVO
========================= */
add_action('wp_ajax_save_titolo_abilitativo','save_titolo_abilitativo');
function save_titolo_abilitativo(){

    check_ajax_referer('tesserati_nonce','nonce');

    $user_id = intval($_POST['user_id']);
    $value   = sanitize_text_field($_POST['value']);

    update_field('field_684cacb5f7eaa', $value, 'user_'.$user_id);

    wp_send_json_success(['value'=>$value]);
}

/* =========================
   LMS CORSI
========================= */
function get_lms_courses(){
    $courses = get_transient('lms_courses_list');
    if($courses !== false) return $courses;

    $query = get_posts([
        'post_type' => 'stm-courses',
        'posts_per_page' => -1,
        'post_status' => 'publish'
    ]);

    $courses = [];
    foreach($query as $c){
        $courses[] = ['id'=>$c->ID,'title'=>$c->post_title];
    }

    set_transient('lms_courses_list',$courses,3600);
    return $courses;
}

/* =========================
   CHECK ISCRIZIONE
========================= */
function is_user_enrolled($user_id, $course_id){
    global $wpdb;
    return $wpdb->get_var($wpdb->prepare("\n        SELECT COUNT(*) FROM {$wpdb->prefix}stm_lms_user_courses\n        WHERE user_id=%d AND course_id=%d\n    ", $user_id, $course_id)) > 0;
}

/* =========================
   SAVE CORSO (FIX MINIMO)
========================= */
add_action('wp_ajax_save_corso_num','save_corso_num');
function save_corso_num(){

    check_ajax_referer('tesserati_nonce','nonce');

    $user_id = intval($_POST['user_id']);
    $value   = trim($_POST['value']);

    // SOLO numero max 3 cifre
    if(preg_match('/^\d{1,3}$/',$value)){
        update_field('field_69ff934ced6c2', intval($value), 'user_'.$user_id);
        wp_send_json_success(['value'=>$value]);
    }

    if($value === ''){
        update_field('field_69ff934ced6c2', '', 'user_'.$user_id);
        wp_send_json_success(['value'=>'']);
    }

    wp_send_json_error();
}

/* =========================
   SHORTCODE
========================= */
add_shortcode('situazione_tesserati', function () {

    if (!utente_autorizzato()) return '<p>Accesso riservato.</p>';

    $nonce = wp_create_nonce('tesserati_nonce');

    $user = wp_get_current_user();
    $regione_user = get_field('field_684726b86fcd2','user_'.$user->ID);

    ob_start(); ?>

<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">

<style>
#tesseratiTable { font-size:10px; width:100%; table-layout:fixed !important; }
#tesseratiTable th { font-size:10px; }
#tesseratiTable th,
#tesseratiTable td {
    white-space:normal !important;
    word-wrap:break-word;
    overflow-wrap:break-word;
}
.editable { background:#e6f7ff; cursor:pointer; }
.enrolled { color:green; font-weight:bold; }
.not-enrolled { color:red; }

#popupCorso {
    position:fixed;
    top:0; left:0;
    width:100%; height:100%;
    background:rgba(0,0,0,0.5);
    display:none;
    align-items:center;
    justify-content:center;
    z-index:9999;
}
#popupCorso .box {
    background:#fff;
    padding:20px;
    width:300px;
}
</style>

<table id="tesseratiTable" class="display">
<thead>
<tr>
<th>Tesserati</th>
<th>Cognome</th>
<th>Nome</th>
<th>Regione</th>
<th>Associazione</th>
<th>Email</th>
<th>Anno</th>
<th>Tipo</th>
<th>Acd=FIE</th>
<th>Corso</th>
<th>Scegli LMS</th>
<th>Stato</th>
<th>Azione</th>
</tr>
</thead>
</table>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>

<script>
jQuery(function($){

let currentRow = null;
let currentCell = null;

let table = $('#tesseratiTable').DataTable({
    processing:true,
    serverSide:true,
    scrollX:false,
    searching:true,
    ordering:true,
    pageLength:50,
    ajax:{
        url:'<?php echo admin_url('admin-ajax.php'); ?>',
        type:'POST',
        data:function(d){
            d.action = 'load_tesserati';
            d.nonce  = '<?php echo $nonce; ?>';
        }
    },
    columns:[
        {data:'codiceSoggetto'},
        {data:'cognome'},
        {data:'nome'},
        {data:'regione'},
        {data:'associazione'},
        {data:'email'},
        {data:'ANNO'},
        {data:'titolo_abilitativo'},
        {data:'esiste_academy'},
        {data:'corso_num', className:'editable'},
        {data:'scegli_lms'},
        {data:'stato_lms'},
        {data:'azione_lms'}
    ],
    columnDefs:[
        { visible:false, targets:3 },
        { visible:false, targets:6 },
        { orderable:false, targets:[9,10,11,12] }
    ],
    language:{ url:"//cdn.datatables.net/plug-ins/1.13.8/i18n/it-IT.json" }
});

table.on('init', function(){
    let regione = "<?php echo esc_js($regione_user ?: 'TUTTE'); ?>";
    $('.dataTables_length label').append(' <span style="margin-left:10px;"><strong>Regione:</strong> '+regione+'</span>');
});

$('#tesseratiTable').on('click','td.editable',function(){
    currentCell = table.cell(this);
    currentRow = table.row(this).data();
    $('#popupInput').val(currentCell.data());
    $('#popupCorso').css('display','flex');
});

$('#popupClose').on('click',function(){
    $('#popupCorso').hide();
});

$('#popupSave').on('click',function(){

    let val = $('#popupInput').val();

    $.post('<?php echo admin_url('admin-ajax.php'); ?>',{
        action:'save_corso_num',
        nonce:'<?php echo $nonce; ?>',
        user_id: currentRow.user_id,
        value: val
    },function(r){

        if(r.success){
            currentCell.data(r.data.value).draw();
        }

        $('#popupCorso').hide();
    });

});

/* ✅ FIX STATO LMS */
$('#tesseratiTable').on('change','.select-lms',function(){

    let user_id = $(this).data('user');
    let course_id = $(this).val();
    let statoCell = $('#stato_'+user_id);
    let enrolledList = $(this).data('enrolled') || [];

    if(!course_id){
        statoCell.html('');
        return;
    }

    if(enrolledList.includes(parseInt(course_id))){
        statoCell.html('<span class="enrolled">ISCRITTO</span>');
    } else {
        statoCell.html('<span class="not-enrolled">NON ISCRITTO</span>');
    }

});

});
</script>

<?php
return ob_get_clean();
});

/* =========================
   LOAD DATI
========================= */
add_action('wp_ajax_load_tesserati','load_tesserati');

function load_tesserati(){

    check_ajax_referer('tesserati_nonce','nonce');
    if (!utente_autorizzato()) wp_send_json_error();

    global $wpdb;

    $current_user = wp_get_current_user();
    $anno_corrente = date('Y');

    $t1 = $wpdb->prefix.'SituazioneTesserati';
    $t2 = $wpdb->prefix.'SituazioneTesserati_RegAss';
    $t3 = $wpdb->prefix.'SituazioneTesserati_Regioni';

    $search = '';
    if(!empty($_POST['search']['value'])){
        $s = '%'.$wpdb->esc_like($_POST['search']['value']).'%';
        $search = $wpdb->prepare(" AND (t1.cognome LIKE %s OR t1.nome LIKE %s OR t1.codiceSoggetto LIKE %s)", $s,$s,$s);
    }

    $where_regione = '';
    if(in_array('editor',$current_user->roles) && !in_array('administrator',$current_user->roles)){
        $regione_user = get_field('field_684726b86fcd2','user_'.$current_user->ID);
        if($regione_user){
            $where_regione = $wpdb->prepare(" AND t3.REGIONE = %s ", $regione_user);
        }
    }

    $rows = $wpdb->get_results($wpdb->prepare("\n        SELECT \n            t1.codiceSoggetto,\n            t1.cognome,\n            t1.nome,\n            COALESCE(t3.REGIONE,'') as regione,\n            t1.matricola as associazione,\n            %d as ANNO,\n            t1.`email principale` as email\n        FROM $t1 t1\n        LEFT JOIN $t2 t2 ON CAST(t1.matricola AS UNSIGNED)=CAST(t2.Matricola AS UNSIGNED)\n        LEFT JOIN $t3 t3 ON t2.IDRE=t3.IDRE\n        WHERE t1.ANNO = %d\n        $where_regione\n        $search\n        LIMIT 5000\n    ", $anno_corrente, $anno_corrente), ARRAY_A);

    $users = $wpdb->get_results("SELECT ID,user_login FROM {$wpdb->users}");
    $map = [];
    foreach ($users as $u) $map[$u->user_login] = $u->ID;

    $courses = get_lms_courses();

    foreach ($rows as &$r) {

        $cod = (string) intval($r['codiceSoggetto']);
        $has_wp_user = isset($map[$cod]);

        if($has_wp_user){

            $uid = $map[$cod];
            $r['user_id'] = $uid;

            // ✅ ACF CORSO
            $acf = get_field('field_69ff934ced6c2','user_'.$uid);
            $r['corso_num'] = $acf ? $acf : '';

            $enrolled = $wpdb->get_col($wpdb->prepare("\n                SELECT course_id FROM {$wpdb->prefix}stm_lms_user_courses WHERE user_id=%d\n            ", $uid));

            // 🔴 FIX JSON
            $select = '<select class="select-lms" id="lms_'.$uid.'" data-user="'.$uid.'" data-enrolled=\''.htmlspecialchars(json_encode(array_map('intval',$enrolled)), ENT_QUOTES, 'UTF-8').'\'>';

            $select .= '<option value="">-- scegli --</option>';

            foreach($courses as $c){
                $color = in_array($c['id'], array_map('intval',$enrolled)) ? 'red' : 'green';
                $select .= '<option style="color:'.$color.';" value="'.$c['id'].'">'.$c['title'].'</option>';
            }

            $select .= '</select>';

            $r['scegli_lms'] = $select;
            $r['stato_lms'] = '<span id="stato_'.$uid.'"></span>';
            $r['azione_lms'] = '<button id="btn_'.$uid.'" class="btn-iscrivi" data-user="'.$uid.'">Iscrivi</button>';

            $current = get_field('field_684cacb5f7eaa','user_'.$uid);
            $choices = get_field_object('field_684cacb5f7eaa')['choices'];

            $select_t = '<select class="select-titolo" data-user="'.$uid.'">';
            foreach($choices as $k=>$v){
                $sel = ($k==$current)?'selected':'';
                $select_t .= '<option value="'.$k.'" '.$sel.'>'.$v.'</option>';
            }
            $select_t .= '</select>';

            $r['titolo_abilitativo'] = $select_t;

        } else {

            $r['corso_num'] = '';
            $r['scegli_lms'] = '';
            $r['stato_lms'] = '';
            $r['azione_lms'] = '';
            $r['titolo_abilitativo'] = '';
        }

        $r['esiste_academy'] = $has_wp_user
            ? '<span style="color:green;">SI</span>'
            : '<span style="color:red;">NO</span>';
    }

    wp_send_json([
        "draw"=>intval($_POST['draw']),
        "recordsTotal"=>count($rows),
        "recordsFiltered"=>count($rows),
        "data"=>$rows
    ]);
}
