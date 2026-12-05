<?php

namespace humhub\modules\designwahl\models;

use humhub\modules\admin\models\UserSearch;
use yii\db\Expression;

/**
 * Administration → Benutzer: standardmäßig nach „Letzter Login“ absteigend sortiert (zuletzt online oben,
 * nie angemeldete Konten am Ende). Spaltenköpfe sortieren weiter wie gewohnt.
 */
class BenutzerSuche extends UserSearch
{
    public function search($params)
    {
        $dataProvider = parent::search($params);
        $dataProvider->sort->attributes['last_login'] = [
            'asc' => [new Expression('user.last_login IS NULL DESC'), 'user.last_login' => SORT_ASC],
            'desc' => [new Expression('user.last_login IS NULL ASC'), 'user.last_login' => SORT_DESC],
        ];
        $dataProvider->sort->defaultOrder = ['last_login' => SORT_DESC];
        return $dataProvider;
    }
}
