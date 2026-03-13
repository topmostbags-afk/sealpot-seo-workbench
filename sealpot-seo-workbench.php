<?php
/**
 * Plugin Name: SEALPOT SEO 深度工作台 Pro
 * Description: SEALPOT 专属 SEO 工具：整合批量元数据修改、多插件兼容、精准内链感应及 Elementor 源码级强制写入。
 * Version: 8.6.2
 * Author: SEALPOT
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// 1. 注册菜单
add_action('admin_menu', function() {
    add_menu_page(
        'SEALPOT SEO', 
        'SEALPOT SEO', 
        'manage_options', 
        'sealpot-seo-workbench', 
        'render_sealpot_seo_page', 
        'dashicons-performance', 
        60
    );
});

// 2. 页面渲染
function render_sealpot_seo_page() {
    ?>
    <style>
        .seo-wrap { max-width: 100%; margin: 20px 20px 0 0; font-family: sans-serif; }
        .seo-main { display: flex; gap: 20px; align-items: flex-start; }
        .seo-left { flex: 1; background: #fff; border: 1px solid #ccd0d4; border-radius: 4px; min-width: 0; }
        
        /* 锁定右侧栏宽度，防止搜索结果过长导致布局塌陷 */
        .seo-right { flex: 0 0 350px; width: 350px; position: sticky; top: 40px; }
        
        .wp-list-table th { background: #f8f9fa; padding: 12px; }
        .seo-edit-input { width: 100%; margin: 4px 0; font-size: 12px; padding: 6px; border: 1px solid #ddd; border-radius: 3px; box-sizing: border-box; }
        .url-slug-info { color: #2271b1; font-size: 11px; margin-bottom: 8px; }
        .source-tag { font-size: 10px; color: #999; display: block; margin-top: 2px; }
        .active-row { background: #edf8ff !important; }

        .panel-card { 
            background: #fff; border: 1px solid #ccd0d4; padding: 20px; border-radius: 4px; 
            box-shadow: 0 2px 4px rgba(0,0,0,0.05); box-sizing: border-box; 
        }
        .match-item { border: 1px solid #eee; padding: 10px; margin-bottom: 8px; border-radius: 4px; cursor: pointer; position: relative; word-break: break-all; }
        .match-item:hover { background: #f0f6fb; }
        .already-linked { border-left: 4px solid #46b450 !important; background: #f0fdf4; opacity: 0.8; cursor: not-allowed; }
        .link-badge { position: absolute; right: 10px; top: 10px; background: #46b450; color: #fff; font-size: 10px; padding: 2px 6px; border-radius: 10px; }
        .match-post-title { font-size: 10px; color: #777; margin-bottom: 4px; border-bottom: 1px dashed #eee; padding-bottom: 2px; }

        .modal-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,0.7); z-index:9999; }
        .editor-modal { display:none; position:fixed; inset:5% 10%; background:#fff; z-index:10000; border-radius:8px; flex-direction:column; padding:20px; }
        #fullHTMLEditor { flex:1; width:100%; font-family: monospace; font-size:13px; margin: 15px 0; padding:10px; border:1px solid #ccc; box-sizing: border-box; }

        #loading-shield { display:none; position:fixed; inset:0; background:rgba(255,255,255,0.7); z-index:10001; justify-content:center; align-items:center; font-weight:bold; }
    </style>

    <div id="loading-shield">⏳ SEALPOT 正在处理中...</div>

    <div class="modal-overlay" onclick="closeHTMLEditor()"></div>
    <div class="editor-modal" id="editorModal">
        <div style="display:flex; justify-content:space-between; align-items:center;">
            <h3 id="modalTitle" style="margin:0">源码级 HTML 直接编辑 (SEALPOT 强制模式)</h3>
            <button class="button" onclick="closeHTMLEditor()">关闭</button>
        </div>
        <textarea id="fullHTMLEditor" placeholder="正在读取数据库内容..."></textarea>
        <div style="text-align:right;">
            <span style="color:#d63638; font-size:12px; margin-right:20px;">* 修改将绕过编辑器直接写入 $wpdb 并清理 Elementor 缓存</span>
            <button class="button button-primary button-large" onclick="saveRawHTML()">保存并同步</button>
        </div>
    </div>

    <div class="wrap seo-wrap">
        <h1>🦭 SEALPOT SEO 深度工作台 Pro</h1>
        <div class="seo-main">
            <div class="seo-left">
                <div style="padding:15px; border-bottom:1px solid #eee; display:flex; gap:10px; align-items:center;">
                    <input type="text" id="postSearch" placeholder="搜索文章标题..." style="flex:1">
                    <button class="button button-primary" onclick="loadPosts(1)">搜索/刷新</button>
                    <button class="button button-primary" style="background:#46b450; border-color:#46b450" onclick="saveAllMeta()">批量保存选中修改</button>
                </div>
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th width="5%"><input type="checkbox" id="selectAllPosts"></th>
                            <th width="30%">标题与别名</th>
                            <th width="20%">Focus Keyword</th>
                            <th width="22%">SEO Title</th>
                            <th width="23%">SEO Description</th>
                        </tr>
                    </thead>
                    <tbody id="mainPostList"></tbody>
                </table>
                <div id="pagination" style="padding:15px; text-align:right;"></div>
            </div>

            <div class="seo-right">
                <div class="panel-card" id="rightPanel">
                    <h3 style="margin-top:0">批量精准加链</h3>
                    <p style="font-size:12px; color:#666;">在左侧勾选文章，输入搜索词感应加链位置。</p>
                    <div style="margin-bottom:15px;">
                        <label><b>搜索词:</b></label>
                        <input type="text" id="targetKW" class="seo-edit-input" placeholder="输入词汇自动扫描..." oninput="scanSelectedPosts()">
                    </div>
                    <div style="margin-bottom:15px;">
                        <label><b>跳转 URL:</b></label>
                        <input type="text" id="targetURL" class="seo-edit-input" placeholder="https://...">
                    </div>
                    <div id="matchList" style="max-height:450px; overflow-y:auto; margin-bottom:15px; border:1px solid #eee; padding:5px; background:#f9f9f9;">
                        <p style="color:#999; text-align:center; padding:20px;">等待勾选及输入...</p>
                    </div>
                    <button class="button button-primary button-large" style="width:100%" onclick="applyPrecisionLinks()">执行加链任务</button>
                    <p style="text-align:center; margin-top:15px;">
                        <a href="javascript:void(0)" onclick="openHTMLEditor()">编辑当前选中文章源码</a>
                    </p>
                </div>
            </div>
        </div>
    </div>

    <script>
    const $ = jQuery;
    let currentPost = null; 
    let allPosts = []; 

    $(document).ready(() => {
        loadPosts(1);
        $('#selectAllPosts').on('change', function() {
            $('.post-checker').prop('checked', $(this).prop('checked'));
            scanSelectedPosts();
        });
        $(document).on('change', '.post-checker', scanSelectedPosts);
    });

    function loadPosts(page) {
        const s = $('#postSearch').val();
        $('#mainPostList').html('<tr><td colspan="5">加载中...</td></tr>');
        $.get(ajaxurl, { action: 'seo_load_all', paged: page, s: s }, (res) => {
            if(res.success) {
                allPosts = res.data.posts;
                let html = '';
                allPosts.forEach(p => {
                    html += `
                    <tr id="row-${p.id}" onclick="selectPost(${p.id})">
                        <td><input type="checkbox" class="post-checker" value="${p.id}" onclick="event.stopPropagation()"></td>
                        <td>
                            <strong style="cursor:pointer;color:#2271b1" onclick="openHTMLEditorByPost(${p.id})">${p.title}</strong>
                            <div class="url-slug-info">/${p.slug}</div>
                            <input type="text" class="seo-edit-input meta-slug" data-id="${p.id}" value="${p.slug}" onclick="event.stopPropagation()">
                        </td>
                        <td>
                            <input type="text" class="seo-edit-input meta-kw" data-id="${p.id}" value="${p.focus_kw}" onclick="event.stopPropagation()">
                        </td>
                        <td>
                            <textarea class="seo-edit-input meta-title" data-id="${p.id}" rows="2" onclick="event.stopPropagation()">${p.seo_title}</textarea>
                            <span class="source-tag">${p.seo_source} 模式</span>
                        </td>
                        <td>
                            <textarea class="seo-edit-input meta-desc" data-id="${p.id}" rows="2" onclick="event.stopPropagation()">${p.seo_desc}</textarea>
                        </td>
                    </tr>`;
                });
                $('#mainPostList').html(html);
                renderPager(res.data.total_pages, page);
            }
        });
    }

    function selectPost(id) {
        currentPost = allPosts.find(p => p.id == id);
        $('tr').removeClass('active-row');
        $(`#row-${id}`).addClass('active-row');
    }

    function scanSelectedPosts() {
        const kw = $('#targetKW').val().trim();
        const selectedPostIds = [];
        $('.post-checker:checked').each(function() { selectedPostIds.push(parseInt($(this).val())); });

        if(!kw || selectedPostIds.length === 0) {
            $('#matchList').html('<p style="color:#999;text-align:center;padding:20px;">选择文章并输入词汇...</p>');
            return;
        }

        let html = '';
        let globalMatchFound = false;

        selectedPostIds.forEach(pid => {
            const post = allPosts.find(p => p.id === pid);
            if(!post) return;

            const fullHTML = post.content;
            const quotedKw = kw.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
            const regex = new RegExp(`(?![^<]*>)${quotedKw}`, 'gi');
            
            let match;
            let indexInPost = 0;
            while ((match = regex.exec(fullHTML)) !== null) {
                indexInPost++;
                globalMatchFound = true;
                const prevFragment = fullHTML.substring(0, match.index);
                const isInsideLink = /<a\b[^>]*>[^<]*$/i.test(prevFragment);
                const start = Math.max(0, match.index - 30);
                const end = Math.min(fullHTML.length, match.index + kw.length + 30);
                let preview = fullHTML.substring(start, end).replace(/<[^>]+>/g, '');

                html += `
                <div class="match-item ${isInsideLink ? 'already-linked' : ''}" onclick="${isInsideLink ? '' : "$(this).find('input').click()"}">
                    <div class="match-post-title">📄 ${post.title.substring(0,25)}...</div>
                    <input type="checkbox" class="match-idx" data-postid="${pid}" data-idx="${indexInPost}" ${isInsideLink ? 'disabled' : ''} onclick="event.stopPropagation()">
                    <span>匹配 #${indexInPost}</span> ${isInsideLink ? '<span class="link-badge">已链</span>' : ''}
                    <div class="context-preview">...${preview}...</div>
                </div>`;
            }
        });
        $('#matchList').html(globalMatchFound ? html : '<p style="color:#d63638;text-align:center;padding:20px;">未匹配到任何词汇</p>');
    }

    window.saveAllMeta = function() {
        let metaData = [];
        $('.meta-title').each(function() {
            const id = $(this).data('id');
            metaData.push({
                id: id,
                title: $(this).val(),
                desc: $(`.meta-desc[data-id="${id}"]`).val(),
                slug: $(`.meta-slug[data-id="${id}"]`).val(),
                kw: $(`.meta-kw[data-id="${id}"]`).val()
            });
        });
        $('#loading-shield').css('display','flex');
        $.post(ajaxurl, { action: 'seo_save_meta', data: metaData, nonce: '<?php echo wp_create_nonce("seo_meta_nonce"); ?>' }, (res) => {
            $('#loading-shield').hide();
            if(res.success) alert('SEALPOT: 元数据同步成功！');
        });
    }

    window.applyPrecisionLinks = function() {
        const matches = [];
        $('.match-idx:checked').each(function() {
            matches.push({ postId: $(this).data('postid'), index: $(this).data('idx') });
        });
        const kw = $('#targetKW').val();
        const url = $('#targetURL').val();
        if(!matches.length || !url) return alert('请选择位置并提供 URL');

        $('#loading-shield').css('display','flex');
        $.post(ajaxurl, { 
            action: 'seo_apply_batch_precision', 
            matches: matches, kw: kw, url: url, 
            nonce: '<?php echo wp_create_nonce("seo_meta_nonce"); ?>' 
        }, (res) => {
            $('#loading-shield').hide();
            if(res.success) { alert('SEALPOT: 批量加链完成！'); loadPosts(1); }
        });
    }

    window.openHTMLEditor = function() {
        if(!currentPost) return alert('请先在列表选择文章');
        $('#fullHTMLEditor').val(currentPost.content);
        $('#editorModal, .modal-overlay').css('display','flex');
    }
    window.openHTMLEditorByPost = function(id) {
        selectPost(id);
        setTimeout(openHTMLEditor, 100);
    }
    window.closeHTMLEditor = () => $('#editorModal, .modal-overlay').hide();
    window.saveRawHTML = function() {
        const rawHTML = $('#fullHTMLEditor').val();
        $('#loading-shield').css('display','flex');
        $.post(ajaxurl, {
            action: 'seo_save_raw_html',
            post_id: currentPost.id,
            content: rawHTML,
            nonce: '<?php echo wp_create_nonce("seo_meta_nonce"); ?>'
        }, (res) => {
            $('#loading-shield').hide();
            if(res.success) { alert('SEALPOT: 源码已强制更新！'); closeHTMLEditor(); loadPosts(1); }
        });
    }

    function renderPager(total, current) {
        let html = '';
        for(let i=1; i<=total; i++) html += `<button class="button ${i==current?'button-primary':''}" onclick="loadPosts(${i})">${i}</button> `;
        $('#pagination').html(html);
    }
    </script>
    <?php
}

/**
 * 3. 后端逻辑块 (WP-AJAX 处理)
 */

// 获取数据逻辑
add_action('wp_ajax_seo_load_all', function() {
    $paged = intval($_GET['paged']);
    $s = sanitize_text_field($_GET['s']);
    $query = new WP_Query(['post_type' => 'post', 'posts_per_page' => 15, 'paged' => $paged, 's' => $s, 'post_status' => 'any']);

    $posts = [];
    while($query->have_posts()) {
        $query->the_post();
        $id = get_the_ID();
        
        $seo_title = get_post_meta($id, '_yoast_wpseo_title', true) ?: (get_post_meta($id, 'rank_math_title', true) ?: get_post_meta($id, '_aioseo_title', true));
        $seo_desc = get_post_meta($id, '_yoast_wpseo_metadesc', true) ?: (get_post_meta($id, 'rank_math_description', true) ?: get_post_meta($id, '_aioseo_description', true));
        $focus_kw = get_post_meta($id, '_yoast_wpseo_focuskw', true) ?: get_post_meta($id, 'rank_math_focus_keyword', true);
        
        $source = get_post_meta($id, '_yoast_wpseo_title', true) ? 'Yoast' : (get_post_meta($id, 'rank_math_title', true) ? 'RankMath' : 'Generic');

        $posts[] = [
            'id' => $id,
            'title' => get_the_title(),
            'slug' => get_post_field('post_name', $id),
            'content' => get_post_field('post_content', $id),
            'seo_title' => $seo_title ?: get_the_title(),
            'seo_desc' => $seo_desc ?: '',
            'focus_kw' => $focus_kw ?: '',
            'seo_source' => $source
        ];
    }
    wp_send_json_success(['posts' => $posts, 'total_pages' => $query->max_num_pages]);
});

// 保存元数据逻辑
add_action('wp_ajax_seo_save_meta', function() {
    check_ajax_referer('seo_meta_nonce', 'nonce');
    foreach ($_POST['data'] as $item) {
        $id = intval($item['id']);
        wp_update_post(['ID' => $id, 'post_name' => sanitize_title($item['slug'])]);
        
        update_post_meta($id, '_yoast_wpseo_title', sanitize_text_field($item['title']));
        update_post_meta($id, 'rank_math_title', sanitize_text_field($item['title']));
        update_post_meta($id, '_yoast_wpseo_metadesc', sanitize_textarea_field($item['desc']));
        update_post_meta($id, 'rank_math_description', sanitize_textarea_field($item['desc']));
        update_post_meta($id, '_yoast_wpseo_focuskw', sanitize_text_field($item['kw']));
        update_post_meta($id, 'rank_math_focus_keyword', sanitize_text_field($item['kw']));
    }
    wp_send_json_success();
});

// 精准加链算法 (SEALPOT 核心)
function sealpot_precision_linker($content, $kw, $url, $target_indices) {
    $blocks = [];
    $content = preg_replace_callback('/<(h[1-6]|a)[^>]*>.*?<\/ \1>/is', function($m) use (&$blocks) {
        $key = "###B" . count($blocks) . "###";
        $blocks[$key] = $m[0];
        return $key;
    }, $content);

    $tags = [];
    $content = preg_replace_callback('/<[^>]+>/', function($m) use (&$tags) {
        $key = "###T" . count($tags) . "###";
        $tags[$key] = $m[0];
        return $key;
    }, $content);

    $count = 0; $has_changed = false;
    $quoted_kw = preg_quote($kw, '/');
    $content = preg_replace_callback("/$quoted_kw/ui", function($m) use (&$count, $target_indices, $url, &$has_changed) {
        $count++;
        if (in_array($count, $target_indices)) {
            $has_changed = true;
            return '<a href="' . $url . '" target="_blank">' . $m[0] . '</a>';
        }
        return $m[0];
    }, $content);

    $content = strtr($content, $tags);
    $content = strtr($content, $blocks);
    return ['content' => $content, 'changed' => $has_changed];
}

// 批量加链处理
add_action('wp_ajax_seo_apply_batch_precision', function() {
    check_ajax_referer('seo_meta_nonce', 'nonce');
    $matches = $_POST['matches']; 
    $kw = $_POST['kw'];
    $url = esc_url($_POST['url']);
    $grouped = [];
    foreach($matches as $m) { $grouped[$m['postId']][] = intval($m['index']); }

    global $wpdb;
    foreach($grouped as $post_id => $indices) {
        $content = get_post_field('post_content', $post_id);
        $result = sealpot_precision_linker($content, $kw, $url, $indices);
        if($result['changed']) {
            $wpdb->update($wpdb->posts, ['post_content' => $result['content']], ['ID' => $post_id]);
            delete_post_meta($post_id, '_elementor_data');
            if (class_exists('\Elementor\Plugin')) {
                \Elementor\Plugin::$instance->documents->get($post_id)->save(['post_content' => $result['content']]);
                \Elementor\Plugin::$instance->files_manager->clear_cache();
            }
            clean_post_cache($post_id);
        }
    }
    wp_send_json_success();
});

// 源码级强行保存
add_action('wp_ajax_seo_save_raw_html', function() {
    check_ajax_referer('seo_meta_nonce', 'nonce');
    $post_id = intval($_POST['post_id']);
    $content = $_POST['content'];
    global $wpdb;
    $wpdb->update($wpdb->posts, ['post_content' => $content], ['ID' => $post_id]);
    delete_post_meta($post_id, '_elementor_data');
    if (class_exists('\Elementor\Plugin')) {
        \Elementor\Plugin::$instance->documents->get($post_id)->save(['post_content' => $content]);
        \Elementor\Plugin::$instance->files_manager->clear_cache();
    }
    clean_post_cache($post_id);
    wp_send_json_success();
});