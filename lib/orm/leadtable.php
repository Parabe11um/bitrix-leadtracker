<?php

declare(strict_types=1);

namespace Romb\LeadTracker\ORM;

use Bitrix\Main\ORM\Data\DataManager;
use Bitrix\Main\ORM\Fields\DatetimeField;
use Bitrix\Main\ORM\Fields\IntegerField;
use Bitrix\Main\ORM\Fields\StringField;
use Bitrix\Main\ORM\Fields\Validators\LengthValidator;
use Bitrix\Main\ORM\Fields\Validators\RangeValidator;
use Bitrix\Main\ORM\Fields\Validators\RegExpValidator;
use Bitrix\Main\DB\SqlExpression;

/**
 * ORM-сущность заявок веб-форм.
 */
class LeadTable extends DataManager
{
    public const STATUS_NEW = 0;
    public const STATUS_PROCESSED = 1;

    public const CODE_LENGTH = 25;

    public static function getTableName(): string
    {
        return 'b_romb_leadtracker_lead';
    }

    public static function getMap(): array
    {
        return [
            (new IntegerField('ID'))
                ->configurePrimary()
                ->configureAutocomplete(),

            (new StringField('CODE'))
                ->configureRequired()
                ->configureSize(self::CODE_LENGTH)
                ->addValidator(
                    new LengthValidator(
                        self::CODE_LENGTH,
                        self::CODE_LENGTH
                    )
                )
                ->addValidator(
                    new RegExpValidator('/\A[A-Za-z0-9]{25}\z/')
                ),

            (new IntegerField('RESULT_ID'))
                ->configureRequired(),

            (new IntegerField('WEBFORM_ID'))
                ->configureRequired(),

            (new DatetimeField('DATE_CREATED'))
                ->configureUseTimezone(false)
                ->configureDefaultValue(
                    static function (): SqlExpression {
                        return new SqlExpression('CURRENT_TIMESTAMP');
                    }
                ),

            (new IntegerField('STATUS_ID'))
                ->configureDefaultValue(self::STATUS_NEW)
                ->addValidator(
                    new RangeValidator(
                        self::STATUS_NEW,
                        self::STATUS_PROCESSED
                    )
                ),

            (new StringField('IP'))
                ->configureSize(45)
                ->configureDefaultValue('')
                ->addValidator(
                    new LengthValidator(0, 45)
                ),
        ];
    }
}
