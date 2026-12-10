<?php

namespace humhub\modules\maengelmelder\search;

use humhub\modules\content\search\driver\MysqlDriver;
use humhub\modules\content\search\ResultSet;
use humhub\modules\content\search\SearchRequest;
use humhub\modules\maengelmelder\components\Anonym;
use Yii;
use yii\db\ActiveQuery;

/**
 * Suche mit Autor-Filter: Mängelmeldungen nur, wenn man Namen sehen darf (Bauhof, Admins) oder selbst gemeldet hat –
 * sonst ließe sich über „Autor: X“ herausfinden, was X gemeldet hat (Anonym). Eingehängt per DI in Events::onBeforeRequest.
 */
class SuchTreiber extends MysqlDriver
{
    private bool $autorFilter = false;

    public function search(SearchRequest $request): ResultSet
    {
        $this->autorFilter = !empty($request->author);
        try {
            return parent::search($request);
        } finally {
            $this->autorFilter = false;
        }
    }

    protected function addQueryFilterVisibility(ActiveQuery $query): ActiveQuery
    {
        $query = parent::addQueryFilterVisibility($query);
        if ($this->autorFilter && Anonym::containerIds() && !Anonym::namenSichtbar()) {
            $bedingung = ['NOT IN', 'content.contentcontainer_id', Anonym::containerIds()];
            $query->andWhere(Yii::$app->user->isGuest ? $bedingung : ['OR', $bedingung, ['content.created_by' => Yii::$app->user->id]]);
        }
        return $query;
    }
}
