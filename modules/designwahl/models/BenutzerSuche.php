<?php

namespace humhub\modules\designwahl\models;

use humhub\modules\admin\models\UserSearch;
use humhub\modules\designwahl\components\ZuletztAktiv;
use yii\db\Expression;

/**
 * Administration → Benutzer: standardmäßig nach „Zuletzt aktiv“ absteigend (letzte Nutzung, ersatzweise letzte
 * Anmeldung; nie angemeldete Konten am Ende). Spaltenköpfe sortieren weiter wie gewohnt, auch nach „Letzter Login“.
 */
class BenutzerSuche extends UserSearch
{
    public function search($params)
    {
        $dataProvider = parent::search($params);
        $aktiv = ZuletztAktiv::ausdruck();
        $dataProvider->sort->attributes['zuletzt_aktiv'] = [
            'asc' => [new Expression("$aktiv IS NULL, $aktiv ASC")],
            'desc' => [new Expression("$aktiv IS NULL, $aktiv DESC")],
            'label' => \Yii::t('DesignwahlModule.base', 'Zuletzt aktiv'),
        ];
        $dataProvider->sort->attributes['last_login'] = [
            'asc' => [new Expression('user.last_login IS NULL, user.last_login ASC')],
            'desc' => [new Expression('user.last_login IS NULL, user.last_login DESC')],
        ];
        $dataProvider->sort->defaultOrder = ['zuletzt_aktiv' => SORT_DESC];
        return $dataProvider;
    }
}
