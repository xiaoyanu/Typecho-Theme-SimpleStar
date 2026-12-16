<?php

namespace TypechoPlugin\SimpleStarPlugin;

use Typecho\Cookie;
use Typecho\Db;
use Widget\ActionInterface;
use Widget\Base;

if (!defined('__TYPECHO_ROOT_DIR__')) {
    exit;
}

class Like extends Base implements ActionInterface
{
    public function action()
    {
        if (!is_callable([Plugin::class, 'isReady']) || !Plugin::isReady()) {
            $this->response->setStatus(503)->setHeader('Cache-Control', 'no-store')
                ->throwJson(['error' => 'SimpleStar 配套插件暂不可用。']);
        }
        if (!$this->request->isPost()) {
            $this->response->setHeader('Allow', 'POST')->setStatus(405)->throwJson(['error' => '请使用 POST']);
        }
        $this->security->protect();
        $cid = filter_var($_POST['cid'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $liked = $_POST['liked'] ?? null;
        if (!$cid || !in_array($liked, ['0', '1'], true)) {
            $this->response->setStatus(400)->throwJson(['error' => '无效的点赞请求']);
        }

        if (!$this->db->fetchRow(Plugin::publicContent([$cid]))) {
            $this->response->setStatus(404)->throwJson(['error' => '内容不可用']);
        }

        $visitor = Plugin::visitor($liked === '1');
        if ($liked === '1') {
            $name = $this->user->hasLogin() ? $this->user->screenName : Cookie::get('__typecho_remember_author', '');
            $name = trim(strip_tags((string) $name));
            if (!preg_match('/^[^\p{C}@]{1,150}$/uD', $name)) {
                $name = '';
            }
            $insert = $this->db->insert(Plugin::TABLE)->rows([
                'cid' => $cid, 'visitor' => $visitor, 'nickname' => $name, 'created' => time(),
            ]);
            // 重复提交保持原记录，联合主键同时处理并发请求。
            $conflict = $this->db->getAdapter()->getDriver() === 'mysql'
                ? ' ON DUPLICATE KEY UPDATE cid = cid'
                : ' ON CONFLICT (cid, visitor) DO NOTHING';
            $this->db->query($insert->prepare((string) $insert) . $conflict, Db::WRITE);
        } elseif ($visitor !== '') {
            $this->db->query($this->db->delete(Plugin::TABLE)
                ->where('cid = ?', $cid)->where('visitor = ?', $visitor));
        }
        $this->response->throwJson(Plugin::summaries([$cid])[$cid]);
    }
}
