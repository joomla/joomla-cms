<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  Sampledata.testing
 *
 * @copyright   (C) 2017 Open Source Matters, Inc. <https://www.joomla.org>
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

namespace Joomla\Plugin\SampleData\Testing\Extension;

use Joomla\CMS\Application\ApplicationHelper;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Event\Plugin\AjaxEvent;
use Joomla\CMS\Event\SampleData\GetOverviewEvent;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\User\UserHelper;
use Joomla\Component\Categories\Administrator\Model\CategoryModel;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\ParameterType;
use Joomla\Event\SubscriberInterface;
use Joomla\Registry\Registry;

\defined('_JEXEC') or die;

/**
 * Sampledata - Testing Plugin
 *
 * @since  3.8.0
 */
final class Testing extends CMSPlugin implements SubscriberInterface
{
    use DatabaseAwareTrait;

    /**
     * The password of the test users
     *
     * @var    string
     *
     * @since  __DEPLOY_VERSION__
     */
    private const TEST_USER_PASSWORD = 'joomla-testing';

    /**
     * The note set on all items of the testing sample data which have a note field, so that they can be found and removed again
     *
     * @var    string
     *
     * @since  __DEPLOY_VERSION__
     */
    private const SAMPLEDATA_NOTE = 'testing sampledata';

    /**
     * Affects constructor behavior. If true, language files will be loaded automatically.
     *
     * @var    boolean
     *
     * @since  3.8.0
     */
    protected $autoloadLanguage = true;

    /**
     * Holds the category models, one per extension
     *
     * @var    CategoryModel[]
     *
     * @since  __DEPLOY_VERSION__
     */
    private $categoryModels = [];

    /**
     * Holds the menuitem model
     *
     * @var    \Joomla\Component\Menus\Administrator\Model\ItemModel
     *
     * @since  3.8.0
     */
    private $menuItemModel;

    protected $menuModuleMapping = [];

    /**
     * Returns an array of events this subscriber will listen to.
     *
     * @return  array
     *
     * @since 5.3.0
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onSampledataGetOverview'     => 'onSampledataGetOverview',
            'onAjaxSampledataApplyStep1'  => 'onAjaxSampledataApplyStep1',
            'onAjaxSampledataApplyStep2'  => 'onAjaxSampledataApplyStep2',
            'onAjaxSampledataApplyStep3'  => 'onAjaxSampledataApplyStep3',
            'onAjaxSampledataApplyStep4'  => 'onAjaxSampledataApplyStep4',
            'onAjaxSampledataApplyStep5'  => 'onAjaxSampledataApplyStep5',
            'onAjaxSampledataApplyStep6'  => 'onAjaxSampledataApplyStep6',
            'onAjaxSampledataApplyStep7'  => 'onAjaxSampledataApplyStep7',
            'onAjaxSampledataApplyStep8'  => 'onAjaxSampledataApplyStep8',
            'onAjaxSampledataApplyStep9'  => 'onAjaxSampledataApplyStep9',
            'onAjaxSampledataApplyStep10' => 'onAjaxSampledataApplyStep10',
            'onAjaxSampledataApplyStep11' => 'onAjaxSampledataApplyStep11',
            'onAjaxSampledataApplyStep12' => 'onAjaxSampledataApplyStep12',
        ];
    }

    /**
     * Get an overview of the proposed sampledata.
     *
     * @param   GetOverviewEvent $event  Event instance
     *
     * @return  void
     *
     * @since  3.8.0
     */
    public function onSampledataGetOverview(GetOverviewEvent $event): void
    {
        $data              = new \stdClass();
        $data->name        = $this->_name;
        $data->title       = $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_OVERVIEW_TITLE');
        $data->description = $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_OVERVIEW_DESC');
        $data->icon        = 'bolt';
        $data->steps       = 12;

        $event->addResult($data);
    }

    /**
     * First step to enter the sampledata. Tags
     *
     * @param   AjaxEvent $event  Event instance
     *
     * @return  void
     *
     * @since  3.8.0
     */
    public function onAjaxSampledataApplyStep1(AjaxEvent $event): void
    {
        if ($this->getApplication()->getInput()->get('type') !== $this->_name) {
            return;
        }

        if (!ComponentHelper::isEnabled('com_tags') || !$this->getApplication()->getIdentity()->authorise('core.edit', 'com_tags')) {
            $response            = [];
            $response['success'] = true;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_SKIPPED', 1, 'com_tags');

            $event->addResult($response);
            return;
        }

        /** @var \Joomla\Component\Tags\Administrator\Model\TagModel $model */
        $model  = $this->getApplication()->bootComponent('com_tags')->getMVCFactory()->createModel('Tag', 'Administrator', ['ignore_request' => true]);
        $access = (int) $this->getApplication()->get('access', 1);
        $user   = $this->getApplication()->getIdentity();
        $tagIds = [];

        // Create first three tags.
        for ($i = 0; $i <= 2; $i++) {
            $title = $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_TAG_' . $i . '_TITLE');
            $tag   = [
                'id'              => 0,
                'title'           => $title,
                'alias'           => ApplicationHelper::stringURLSafe($title),
                'parent_id'       => 1,
                'published'       => 1,
                'access'          => $access,
                'created_user_id' => $user->id,
                'language'        => '*',
                'description'     => '',
                'note'            => self::SAMPLEDATA_NOTE,
            ];

            try {
                if (!$model->save($tag)) {
                    $this->getApplication()->getLanguage()->load('com_tags');
                    throw new \Exception($this->getApplication()->getLanguage()->_($model->getError()));
                }
            } catch (\Exception $e) {
                $response            = [];
                $response['success'] = false;
                $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 1, $e->getMessage());

                $event->addResult($response);
                return;
            }

            $tagIds[] = $model->getState('tag.id');
        }

        // Create fourth tag as child of the third.
        $title = $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_TAG_3_TITLE');
        $tag   = [
            'id'              => 0,
            'title'           => $title,
            'alias'           => ApplicationHelper::stringURLSafe($title),
            'parent_id'       => $tagIds[2],
            'published'       => 1,
            'access'          => $access,
            'created_user_id' => $user->id,
            'language'        => '*',
            'description'     => '',
            'note'            => self::SAMPLEDATA_NOTE,
        ];

        try {
            if (!$model->save($tag)) {
                $this->getApplication()->getLanguage()->load('com_tags');
                throw new \Exception($this->getApplication()->getLanguage()->_($model->getError()));
            }
        } catch (\Exception $e) {
            $response            = [];
            $response['success'] = false;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 1, $e->getMessage());

            $event->addResult($response);
            return;
        }

        $tagIds[] = $model->getState('tag.id');

        // Create a fifth tag as child of the fourth and an unpublished sixth tag.
        foreach ([4 => ['parent_id' => $tagIds[3], 'published' => 1], 5 => ['parent_id' => 1, 'published' => 0]] as $i => $values) {
            $title = $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_TAG_' . $i . '_TITLE');
            $tag   = [
                'id'              => 0,
                'title'           => $title,
                'alias'           => ApplicationHelper::stringURLSafe($title),
                'parent_id'       => $values['parent_id'],
                'published'       => $values['published'],
                'access'          => $access,
                'created_user_id' => $user->id,
                'language'        => '*',
                'description'     => '',
                'note'            => self::SAMPLEDATA_NOTE,
            ];

            try {
                if (!$model->save($tag)) {
                    $this->getApplication()->getLanguage()->load('com_tags');
                    throw new \Exception($this->getApplication()->getLanguage()->_($model->getError()));
                }
            } catch (\Exception $e) {
                $response            = [];
                $response['success'] = false;
                $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 1, $e->getMessage());

                $event->addResult($response);
                return;
            }

            $tagIds[] = $model->getState('tag.id');
        }

        // Storing IDs in UserState for later usage.
        $this->getApplication()->setUserState('sampledata.testing.tags', $tagIds);

        $response            = [];
        $response['success'] = true;
        $response['message'] = $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_STEP1_SUCCESS');

        $event->addResult($response);
    }

    /**
     * Second step to enter the sampledata. Banners
     *
     * @param AjaxEvent $event Event instance
     *
     * @return  void
     *
     * @since  3.8.0
     */
    public function onAjaxSampledataApplyStep2(AjaxEvent $event): void
    {
        if ($this->getApplication()->getInput()->get('type') !== $this->_name) {
            return;
        }

        if (!ComponentHelper::isEnabled('com_banners') || !$this->getApplication()->getIdentity()->authorise('core.edit', 'com_banners')) {
            $response            = [];
            $response['success'] = true;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_SKIPPED', 2, 'com_banners');

            $event->addResult($response);
            return;
        }

        $factory = $this->getApplication()->bootComponent('com_banners')->getMVCFactory();

        /** @var \Joomla\Component\Banners\Administrator\Model\ClientModel $clientModel */
        $clientModel = $factory->createModel('Client', 'Administrator', ['ignore_request' => true]);

        /** @var \Joomla\Component\Banners\Administrator\Model\BannerModel $bannerModel */
        $bannerModel = $factory->createModel('Banner', 'Administrator', ['ignore_request' => true]);

        $user = $this->getApplication()->getIdentity();

        // Add categories.
        $categories   = [];
        $categories[] = [
            'title'     => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_BANNERS_CATEGORY_0_TITLE'),
            'parent_id' => 1,
        ];

        try {
            $catIds = $this->addCategories($categories, 'com_banners', 1);
        } catch (\Exception $e) {
            $response            = [];
            $response['success'] = false;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 2, $e->getMessage());

            $event->addResult($response);
            return;
        }

        $this->getApplication()->setUserState('sampledata.testing.banners.catids', $catIds);

        // Add Clients.
        $clients     = [];
        $clients[]   = [
            'name'              => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_BANNERS_CLIENT_1_NAME'),
            'contact'           => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_BANNERS_CLIENT_1_CONTACT'),
            'purchase_type'     => -1,
            'track_clicks'      => -1,
            'track_impressions' => -1,
        ];
        $clients[]   = [
            'name'              => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_BANNERS_CLIENT_2_NAME'),
            'contact'           => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_BANNERS_CLIENT_2_CONTACT'),
            'email'             => 'banner@example.com',
            'purchase_type'     => -1,
            'track_clicks'      => 0,
            'track_impressions' => 0,
        ];
        $clients[]   = [
            'name'              => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_BANNERS_CLIENT_3_NAME'),
            'contact'           => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_BANNERS_CLIENT_3_CONTACT'),
            'purchase_type'     => -1,
            'track_clicks'      => 0,
            'track_impressions' => 0,
        ];
        $clientIds   = [];

        foreach ($clients as $client) {
            // Set values which are always the same.
            $client['id']        = 0;
            $client['email']     = 'banner@example.com';
            $client['state']     = 1;
            $client['metakey']   = '';
            $client['extrainfo'] = '';

            try {
                if (!$clientModel->save($client)) {
                    $this->getApplication()->getLanguage()->load('com_banners');
                    throw new \Exception($this->getApplication()->getLanguage()->_($clientModel->getError()));
                }
            } catch (\Exception $e) {
                $response            = [];
                $response['success'] = false;
                $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 2, $e->getMessage());

                $event->addResult($response);
                return;
            }

            $clientIds[] = $clientModel->getState('client.id');
        }

        $this->getApplication()->setUserState('sampledata.testing.banners.clientids', $clientIds);

        // Add Banners.
        $banners   = [];
        $banners[] = [
            'cid'         => $clientIds[2],
            'name'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_BANNERS_BANNER_1_NAME'),
            'clickurl'    => 'https://community.joomla.org/the-joomla-shop.html',
            'catid'       => $catIds[0],
            'description' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_BANNERS_BANNER_1_DESC'),
            'ordering'    => 1,
            'params'      => '{"imageurl":"images/banners/shop-ad-books.jpg","width":"","height":"","alt":"Joomla! Books"}',
        ];
        $banners[] = [
            'cid'         => $clientIds[1],
            'name'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_BANNERS_BANNER_2_NAME'),
            'clickurl'    => 'https://shop.joomla.org',
            'catid'       => $catIds[0],
            'description' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_BANNERS_BANNER_2_DESC'),
            'ordering'    => 2,
            'params'      => '{"imageurl":"images/banners/shop-ad.jpg","width":"","height":"","alt":"Joomla! Shop"}',
        ];
        $banners[] = [
            'cid'         => $clientIds[0],
            'name'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_BANNERS_BANNER_3_NAME'),
            'clickurl'    => 'https://www.joomla.org/sponsor.html',
            'catid'       => $catIds[0],
            'description' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_BANNERS_BANNER_3_DESC'),
            'ordering'    => 3,
            'params'      => '{"imageurl":"images/banners/white.png","width":"","height":"","alt":""}',
        ];
        $banners[] = [
            'cid'              => $clientIds[0],
            'name'             => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_BANNERS_BANNER_4_NAME'),
            'clickurl'         => 'https://volunteers.joomla.org',
            'catid'            => $catIds[0],
            'description'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_BANNERS_BANNER_4_DESC'),
            'ordering'         => 4,
            'type'             => 1,
            'custombannercode' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_BANNERS_BANNER_4_CODE'),
            'params'           => '{"imageurl":"","width":"","height":"","alt":""}',
        ];
        $banners[] = [
            'cid'          => $clientIds[1],
            'name'         => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_BANNERS_BANNER_5_NAME'),
            'clickurl'     => 'https://shop.joomla.org',
            'catid'        => $catIds[0],
            'description'  => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_BANNERS_BANNER_5_DESC'),
            'ordering'     => 5,
            'sticky'       => 1,
            'imptotal'     => 1000,
            'impmade'      => 250,
            'clicks'       => 12,
            'publish_up'   => Factory::getDate('-1 month')->toSql(),
            'publish_down' => Factory::getDate('+1 month')->toSql(),
            'params'       => '{"imageurl":"images/banners/osmbanner1.png","width":"","height":"","alt":"Open Source Matters"}',
        ];
        $banners[] = [
            'cid'           => $clientIds[2],
            'name'          => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_BANNERS_BANNER_6_NAME'),
            'clickurl'      => 'https://www.joomla.org',
            'catid'         => $catIds[0],
            'description'   => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_BANNERS_BANNER_6_DESC'),
            'ordering'      => 6,
            'purchase_type' => 3,
            'publish_up'    => Factory::getDate('-2 months')->toSql(),
            'publish_down'  => Factory::getDate('-1 day')->toSql(),
            'params'        => '{"imageurl":"images/banners/osmbanner2.png","width":"","height":"","alt":"Open Source Matters"}',
        ];
        $bannerIds = [];

        foreach ($banners as $banner) {
            // Set values which are always the same.
            $banner['id']               = 0;
            $banner['type']             = $banner['type'] ?? 0;
            $banner['state']            = 1;
            $banner['alias']            = ApplicationHelper::stringURLSafe($banner['name']);
            $banner['custombannercode'] = $banner['custombannercode'] ?? '';
            $banner['metakey']          = '';
            $banner['purchase_type']    = $banner['purchase_type'] ?? -1;
            $banner['created_by']       = $user->id;
            $banner['created_by_alias'] = 'Joomla';
            $banner['language']         = 'en-GB';

            try {
                if (!$bannerModel->save($banner)) {
                    $this->getApplication()->getLanguage()->load('com_banners');
                    throw new \Exception($this->getApplication()->getLanguage()->_($bannerModel->getError()));
                }
            } catch (\Exception $e) {
                $response            = [];
                $response['success'] = false;
                $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 2, $e->getMessage());

                $event->addResult($response);
                return;
            }

            $bannerIds[] = (int) $bannerModel->getState('banner.id');
        }

        // Some impressions and clicks of the last days for the tracks view
        for ($day = 1; $day <= 3; $day++) {
            foreach ([1 => 40 * $day, 2 => 3 * $day] as $type => $count) {
                $track = (object) [
                    'track_date' => Factory::getDate('-' . $day . ' days')->format('Y-m-d H:00:00'),
                    'track_type' => $type,
                    'banner_id'  => $bannerIds[4],
                    'count'      => $count,
                ];

                $this->getDatabase()->insertObject('#__banner_tracks', $track);
            }
        }

        $response            = [];
        $response['success'] = true;
        $response['message'] = $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_STEP2_SUCCESS');

        $event->addResult($response);
    }

    /**
     * Third step to enter the sampledata. Users, user groups, access levels and user notes
     *
     * @param   AjaxEvent  $event  Event instance
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function onAjaxSampledataApplyStep3(AjaxEvent $event): void
    {
        if ($this->getApplication()->getInput()->get('type') !== $this->_name) {
            return;
        }

        if (!ComponentHelper::isEnabled('com_users') || !$this->getApplication()->getIdentity()->authorise('core.edit', 'com_users')) {
            $response            = [];
            $response['success'] = true;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_SKIPPED', 3, 'com_users');

            $event->addResult($response);
            return;
        }

        try {
            [$groupId, $accessLevel] = $this->addAccessLevel();

            $userIds = $this->addUsers($groupId);

            $noteCatIds = $this->addCategories(
                [
                    [
                        'title'     => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_USERS_CATEGORY_0_TITLE'),
                        'parent_id' => 1,
                    ],
                ],
                'com_users',
                1
            );

            $this->addUserNotes($userIds, $noteCatIds[0]);
        } catch (\Exception $e) {
            $response            = [];
            $response['success'] = false;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 3, $e->getMessage());

            $event->addResult($response);
            return;
        }

        $this->getApplication()->setUserState('sampledata.testing.accesslevel', $accessLevel);
        $this->getApplication()->setUserState('sampledata.testing.users', $userIds);

        $response            = [];
        $response['success'] = true;
        $response['message'] = $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_STEP3_SUCCESS');

        $event->addResult($response);
    }

    /**
     * Fourth step to enter the sampledata. Custom fields
     *
     * @param   AjaxEvent  $event  Event instance
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function onAjaxSampledataApplyStep4(AjaxEvent $event): void
    {
        if ($this->getApplication()->getInput()->get('type') !== $this->_name) {
            return;
        }

        if (!ComponentHelper::isEnabled('com_fields') || !$this->getApplication()->getIdentity()->authorise('core.edit', 'com_fields')) {
            $response            = [];
            $response['success'] = true;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_SKIPPED', 4, 'com_fields');

            $event->addResult($response);
            return;
        }

        $contexts = [
            'article'  => 'com_content.article',
            'category' => 'com_content.categories',
            'contact'  => 'com_contact.contact',
            'user'     => 'com_users.user',
        ];
        $fieldIds = [];

        try {
            foreach ($contexts as $key => $context) {
                $fieldIds[$key] = $this->addFields($key, $context);
            }

            // The users exist already, so their values can be stored right away
            $userIds = (array) $this->getApplication()->getUserState('sampledata.testing.users', []);

            if (isset($userIds['author'], $userIds['customer'])) {
                $this->addFieldValues(
                    $fieldIds['user'],
                    [
                        $userIds['author']   => ['text' => 'Wombat Avenue 1, Canberra', 'list' => '1', 'calendar' => '1980-04-12 00:00:00'],
                        $userIds['customer'] => ['text' => 'Orange Grove 7, Mildura', 'list' => '3', 'calendar' => '1995-11-30 00:00:00'],
                    ]
                );
            }
        } catch (\Exception $e) {
            $response            = [];
            $response['success'] = false;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 4, $e->getMessage());

            $event->addResult($response);
            return;
        }

        $this->getApplication()->setUserState('sampledata.testing.fields', $fieldIds);

        $response            = [];
        $response['success'] = true;
        $response['message'] = $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_STEP4_SUCCESS');

        $event->addResult($response);
    }

    /**
     * Fifth step to enter the sampledata. Content categories
     *
     * @param AjaxEvent $event Event instance
     *
     * @return  void
     *
     * @since  3.8.0
     */
    public function onAjaxSampledataApplyStep5(AjaxEvent $event): void
    {
        if ($this->getApplication()->getInput()->get('type') !== $this->_name) {
            return;
        }

        if (!ComponentHelper::isEnabled('com_content') || !$this->getApplication()->getIdentity()->authorise('core.edit', 'com_content')) {
            $response            = [];
            $response['success'] = true;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_SKIPPED', 5, 'com_content');

            $event->addResult($response);
            return;
        }

        $tagIds     = (array) $this->getApplication()->getUserState('sampledata.testing.tags', []);
        $fieldIds   = (array) $this->getApplication()->getUserState('sampledata.testing.fields', []);
        $workflowId = 0;

        // The workflow is created in this step, so that its ID doesn't have to be passed to the next request
        if (ComponentHelper::isEnabled('com_workflow') && $this->getApplication()->getIdentity()->authorise('core.edit', 'com_workflow')) {
            try {
                [$workflowId] = $this->addWorkflow();
            } catch (\Exception $e) {
                $response            = [];
                $response['success'] = false;
                $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 5, $e->getMessage());

                $event->addResult($response);
                return;
            }
        }

        // Insert first level of categories.
        $categories   = [];
        $categories[] = [
            'title'     => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_TITLE'),
            'parent_id' => 1,
        ];

        try {
            $catIdsLevel1 = $this->addCategories($categories, 'com_content', 1);
        } catch (\Exception $e) {
            $response            = [];
            $response['success'] = false;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 5, $e->getMessage());

            $event->addResult($response);
            return;
        }

        // Insert second level of categories.
        $categories   = [];
        $categories[] = [
            'title'     => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_0_TITLE'),
            'parent_id' => $catIdsLevel1[0],
        ];
        $categories[] = [
            'title'     => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_1_TITLE'),
            'parent_id' => $catIdsLevel1[0],
            'language'  => 'en-GB',
        ];
        $categories[] = [
            'title'     => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_2_TITLE'),
            'parent_id' => $catIdsLevel1[0],
            'tags'      => array_map('strval', \array_slice($tagIds, 1, 2)),
        ];
        $categories[] = [
            'title'       => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_3_TITLE'),
            'description' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_3_DESC'),
            'parent_id'   => $catIdsLevel1[0],
        ];

        try {
            $catIdsLevel2 = $this->addCategories($categories, 'com_content', 2);
        } catch (\Exception $e) {
            $response            = [];
            $response['success'] = false;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 5, $e->getMessage());

            $event->addResult($response);
            return;
        }

        // Insert third level of categories.
        $categories   = [];
        $categories[] = [
            'title'       => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_0_0_TITLE'),
            'description' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_0_0_DESC'),
            'parent_id'   => $catIdsLevel2[0],
        ];
        $categories[] = [
            'title'       => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_1_1_TITLE'),
            'description' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_1_1_DESC'),
            'parent_id'   => $catIdsLevel2[1],
            'params'      => '{"category_layout":"","image":"images/sampledata/parks/banner_cradle.jpg"}',
            'language'    => 'en-GB',
        ];
        $categories[] = [
            'title'       => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_1_2_TITLE'),
            'description' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_1_2_DESC'),
            'parent_id'   => $catIdsLevel2[1],
            'language'    => 'en-GB',
        ];
        $categories[] = [
            'title'       => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_2_3_TITLE'),
            'description' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_2_3_DESC'),
            'parent_id'   => $catIdsLevel2[2],
        ];
        $categories[] = [
            'title'       => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_2_4_TITLE'),
            'description' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_2_4_DESC'),
            'parent_id'   => $catIdsLevel2[2],
            'params'      => $workflowId ? ['workflow_id' => (string) $workflowId] : [],
        ];

        try {
            $catIdsLevel3 = $this->addCategories($categories, 'com_content', 3);
        } catch (\Exception $e) {
            $response            = [];
            $response['success'] = false;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 5, $e->getMessage());

            $event->addResult($response);
            return;
        }

        // Insert fourth level of categories.
        $categories   = [];
        $categories[] = [
            'title'       => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_0_0_0_TITLE'),
            'description' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_0_0_0_DESC'),
            'parent_id'   => $catIdsLevel3[0],
        ];
        $categories[] = [
            'title'       => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_0_0_1_TITLE'),
            'description' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_0_0_1_DESC'),
            'parent_id'   => $catIdsLevel3[0],
        ];
        $categories[] = [
            'title'       => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_0_0_2_TITLE'),
            'description' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_0_0_2_DESC'),
            'parent_id'   => $catIdsLevel3[0],
        ];
        $categories[] = [
            'title'       => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_0_0_3_TITLE'),
            'description' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_0_0_3_DESC'),
            'parent_id'   => $catIdsLevel3[0],
        ];
        $categories[] = [
            'title'       => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_0_0_4_TITLE'),
            'description' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_0_0_4_DESC'),
            'parent_id'   => $catIdsLevel3[0],
        ];
        $categories[] = [
            'title'     => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_1_2_5_TITLE'),
            'parent_id' => $catIdsLevel3[2],
            'language'  => 'en-GB',
        ];
        $categories[] = [
            'title'     => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_1_2_6_TITLE'),
            'parent_id' => $catIdsLevel3[2],
            'language'  => 'en-GB',
        ];

        try {
            $catIdsLevel4 = $this->addCategories($categories, 'com_content', 4);
        } catch (\Exception $e) {
            $response            = [];
            $response['success'] = false;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 5, $e->getMessage());

            $event->addResult($response);
            return;
        }

        // Insert fifth level of categories.
        $categories   = [];
        $categories[] = [
            'title'       => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_0_0_1_0_TITLE'),
            'description' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_0_0_1_0_DESC'),
            'parent_id'   => $catIdsLevel4[1],
        ];
        $categories[] = [
            'title'       => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_0_0_1_1_TITLE'),
            'description' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_0_0_1_1_DESC'),
            'parent_id'   => $catIdsLevel4[1],
        ];
        $categories[] = [
            'title'       => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_0_0_1_2_TITLE'),
            'description' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_0_0_1_2_DESC'),
            'parent_id'   => $catIdsLevel4[1],
        ];
        $categories[] = [
            'title'       => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_0_0_1_3_TITLE'),
            'description' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_0_0_1_3_DESC'),
            'parent_id'   => $catIdsLevel4[1],
        ];
        $categories[] = [
            'title'       => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_0_0_1_4_TITLE'),
            'description' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_0_0_1_4_DESC'),
            'parent_id'   => $catIdsLevel4[1],
        ];
        $categories[] = [
            'title'       => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_0_0_2_5_TITLE'),
            'description' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_0_0_2_5_DESC'),
            'parent_id'   => $catIdsLevel4[2],
        ];
        $categories[] = [
            'title'       => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_0_0_2_6_TITLE'),
            'description' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_0_0_2_6_DESC'),
            'parent_id'   => $catIdsLevel4[2],
        ];
        $categories[] = [
            'title'       => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_0_0_2_7_TITLE'),
            'description' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_CATEGORY_0_0_0_2_7_DESC'),
            'parent_id'   => $catIdsLevel4[2],
        ];

        try {
            $catIdsLevel5 = $this->addCategories($categories, 'com_content', 5);
        } catch (\Exception $e) {
            $response            = [];
            $response['success'] = false;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 5, $e->getMessage());

            $event->addResult($response);
            return;
        }

        // Values of the category fields
        if (!empty($fieldIds['category'])) {
            $this->addFieldValues(
                $fieldIds['category'],
                [
                    $catIdsLevel2[1] => ['text' => 'Australia', 'list' => '1', 'calendar' => '2010-01-01 00:00:00'],
                    $catIdsLevel2[2] => ['text' => 'Mildura', 'list' => '2'],
                ]
            );
        }

        $this->getApplication()->setUserState('sampledata.testing.articles.catids1', $catIdsLevel1);
        $this->getApplication()->setUserState('sampledata.testing.articles.catids2', $catIdsLevel2);
        $this->getApplication()->setUserState('sampledata.testing.articles.catids3', $catIdsLevel3);
        $this->getApplication()->setUserState('sampledata.testing.articles.catids4', $catIdsLevel4);
        $this->getApplication()->setUserState('sampledata.testing.articles.catids5', $catIdsLevel5);

        $response            = [];
        $response['success'] = true;
        $response['message'] = $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_STEP5_SUCCESS');

        $event->addResult($response);
    }

    /**
     * Sixth step to enter the sampledata. Articles
     *
     * @param AjaxEvent $event Event instance
     *
     * @return  void
     *
     * @since  4.0.0
     */
    public function onAjaxSampledataApplyStep6(AjaxEvent $event): void
    {
        if ($this->getApplication()->getInput()->get('type') !== $this->_name) {
            return;
        }

        if (!ComponentHelper::isEnabled('com_content') || !$this->getApplication()->getIdentity()->authorise('core.edit', 'com_content')) {
            $response            = [];
            $response['success'] = true;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_SKIPPED', 6, 'com_content');

            $event->addResult($response);
            return;
        }

        $catIdsLevel1 = $this->getApplication()->getUserState('sampledata.testing.articles.catids1');
        $catIdsLevel2 = $this->getApplication()->getUserState('sampledata.testing.articles.catids2');
        $catIdsLevel3 = $this->getApplication()->getUserState('sampledata.testing.articles.catids3');
        $catIdsLevel4 = $this->getApplication()->getUserState('sampledata.testing.articles.catids4');
        $catIdsLevel5 = $this->getApplication()->getUserState('sampledata.testing.articles.catids5');
        $tagIds       = $this->getApplication()->getUserState('sampledata.testing.tags', []);
        $userIds      = (array) $this->getApplication()->getUserState('sampledata.testing.users', []);
        $fieldIds     = (array) $this->getApplication()->getUserState('sampledata.testing.fields', []);
        $stageIds     = $this->getWorkflowStages((int) $catIdsLevel3[4]);
        $authorId     = $userIds['author'] ?? $this->getApplication()->getIdentity()->id;

        $articles = [
            // Articles 0 - 9
            [
                'catid'    => $catIdsLevel4[0],
                'ordering' => 7,
            ],
            [
                'catid'    => $catIdsLevel5[0],
                'ordering' => 5,
            ],
            [
                'catid'    => $catIdsLevel5[0],
                'ordering' => 6,
            ],
            [
                'catid'    => $catIdsLevel5[0],
                'ordering' => 7,
            ],
            [
                'catid'    => $catIdsLevel4[4],
                'ordering' => 3,
            ],
            [
                'catid'    => $catIdsLevel2[1],
                'ordering' => 1,
            ],
            [
                'catid'    => $catIdsLevel5[2],
                'ordering' => 6,
            ],
            [
                'catid'    => $catIdsLevel2[0],
                'ordering' => 4,
                'featured' => 1,
            ],
            [
                'catid'    => $catIdsLevel4[0],
                'ordering' => 2,
            ],
            [
                'catid'    => $catIdsLevel4[0],
                'ordering' => 1,
            ],
            // Articles 10 - 19
            [
                'catid'  => $catIdsLevel4[6],
                'images' => [
                    'image_intro'            => 'images/sampledata/parks/landscape/250px_cradle_mountain_seen_from_barn_bluff.jpg',
                    'image_intro_alt'        => 'Cradle Mountain',
                    'image_fulltext'         => 'images/sampledata/parks/landscape/800px_cradle_mountain_seen_from_barn_bluff.jpg',
                    'image_fulltext_alt'     => 'Cradle Mountain',
                    'image_fulltext_caption' => 'Source: https://commons.wikimedia.org/wiki/File:Cradle_Mountain_Seen_From_Barn_Bluff.jpg',
                ],
                'ordering' => 1,
            ],
            [
                'catid'    => $catIdsLevel5[2],
                'ordering' => 1,
            ],
            [
                'catid'    => $catIdsLevel2[2],
                'ordering' => 2,
            ],
            [
                'catid'    => $catIdsLevel4[4],
                'ordering' => 5,
            ],
            [
                'catid'    => $catIdsLevel4[4],
                'ordering' => 6,
            ],
            [
                'catid'    => $catIdsLevel5[2],
                'ordering' => 2,
            ],
            [
                'catid'            => $catIdsLevel3[1],
                'ordering'         => 2,
                'created_by'       => $authorId,
                'created_by_alias' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_AUTHOR_ALIAS'),
                'urls'             => json_encode(
                    [
                        'urla'     => 'https://www.australia.com',
                        'urlatext' => 'Australia',
                        'targeta'  => '1',
                        'urlb'     => 'https://parksaustralia.gov.au',
                        'urlbtext' => 'Parks Australia',
                        'targetb'  => '',
                        'urlc'     => 'https://www.joomla.org',
                        'urlctext' => '',
                        'targetc'  => '',
                    ]
                ),
                'metadata' => [
                    'robots' => 'noindex, follow',
                    'author' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_AUTHOR_ALIAS'),
                    'rights' => 'CC BY-SA 4.0',
                ],
            ],
            [
                'catid'      => $catIdsLevel3[1],
                'ordering'   => 1,
                'created_by' => $authorId,
                'attribs'    => [
                    'show_author'      => '0',
                    'show_create_date' => '0',
                    'show_hits'        => '1',
                    'urls_position'    => '1',
                ],
            ],
            [
                'catid'    => $catIdsLevel5[2],
                'ordering' => 3,
            ],
            [
                'catid'    => $catIdsLevel2[2],
                'ordering' => 1,
            ],
            // Articles 20 - 29
            [
                'catid'    => $catIdsLevel2[0],
                'ordering' => 8,
            ],
            [
                'catid'    => $catIdsLevel2[0],
                'ordering' => 9,
            ],
            [
                'catid'    => $catIdsLevel3[3],
                'ordering' => 2,
            ],
            [
                'catid'    => $catIdsLevel2[0],
                'ordering' => 2,
                'tags'     => array_map('strval', $tagIds),
                'featured' => 1,
            ],
            [
                'catid'  => $catIdsLevel4[5],
                'images' => [
                    'image_intro'            => 'images/sampledata/parks/animals/180px_koala_ag1.jpg',
                    'image_intro_alt'        => 'Koala Thumbnail',
                    'image_fulltext'         => 'images/sampledata/parks/animals/800px_koala_ag1.jpg',
                    'image_fulltext_alt'     => 'Koala Climbing Tree',
                    'image_fulltext_caption' => 'Source: https://en.wikipedia.org/wiki/File:Koala-ag1.jpg'
                        . ' Author: Arnaud Gaillard License: Creative Commons Share Alike Attribution Generic 1.0',
                ],
                'ordering' => 2,
            ],
            [
                'catid'    => $catIdsLevel5[3],
                'ordering' => 3,
            ],
            [
                'catid'    => $catIdsLevel5[0],
                'ordering' => 1,
            ],
            [
                'catid'    => $catIdsLevel5[1],
                'ordering' => 2,
            ],
            [
                'catid'    => $catIdsLevel5[4],
                'ordering' => 1,
            ],
            [
                'catid'    => $catIdsLevel5[0],
                'ordering' => 2,
            ],
            // Articles 30 - 39
            [
                'catid'    => $catIdsLevel5[0],
                'ordering' => 3,
            ],
            [
                'catid'    => $catIdsLevel2[0],
                'ordering' => 10,
            ],
            [
                'catid'  => $catIdsLevel4[5],
                'images' => [
                    'image_intro'            => 'images/sampledata/parks/animals/200px_phyllopteryx_taeniolatus1.jpg',
                    'image_intro_alt'        => 'Phyllopteryx',
                    'image_fulltext'         => 'images/sampledata/parks/animals/800px_phyllopteryx_taeniolatus1.jpg',
                    'image_fulltext_alt'     => 'Phyllopteryx',
                    'image_fulltext_caption' => 'Source: https://en.wikipedia.org/wiki/File:Phyllopteryx_taeniolatus1.jpg'
                        . ' Author: Richard Ling License: GNU Free Documentation License v 1.2 or later',
                ],
                'ordering' => 3,
            ],
            [
                'catid'  => $catIdsLevel4[6],
                'images' => [
                    'image_intro'            => 'images/sampledata/parks/landscape/120px_pinnacles_western_australia.jpg',
                    'image_intro_alt'        => 'Pinnacles',
                    'image_fulltext'         => 'images/sampledata/parks/landscape/800px_pinnacles_western_australia.jpg',
                    'image_fulltext_alt'     => 'Pinnacles',
                    'image_fulltext_caption' => 'Source: https://commons.wikimedia.org/wiki/File:Pinnacles_Western_Australia.jpg'
                        . ' Author: Martin Gloss License: GNU Free Documentation license v 1.2 or later.',
                ],
                'ordering' => 4,
            ],
            [
                'catid'    => $catIdsLevel2[0],
                'ordering' => 5,
                'featured' => 1,
            ],
            [
                'catid'    => $catIdsLevel5[2],
                'ordering' => 4,
            ],
            [
                'catid'    => $catIdsLevel5[0],
                'ordering' => 4,
            ],
            [
                'catid'    => $catIdsLevel2[0],
                'ordering' => 11,
            ],
            [
                'catid'    => $catIdsLevel4[0],
                'ordering' => 3,
            ],
            [
                'catid'    => $catIdsLevel5[3],
                'ordering' => 4,
            ],
            // Articles 40 - 49
            [
                'catid'    => $catIdsLevel4[4],
                'ordering' => 1,
            ],
            [
                'catid'    => $catIdsLevel1[0],
                'ordering' => 1,
            ],
            [
                'catid'  => $catIdsLevel4[5],
                'images' => [
                    'image_intro'            => 'images/sampledata/parks/animals/220px_spottedquoll_2005_seanmcclean.jpg',
                    'image_intro_alt'        => 'Spotted Quoll',
                    'image_fulltext'         => 'images/sampledata/parks/animals/789px_spottedquoll_2005_seanmcclean.jpg',
                    'image_fulltext_alt'     => 'Spotted Quoll',
                    'image_fulltext_caption' => 'Source: https://en.wikipedia.org/wiki/File:SpottedQuoll_2005_SeanMcClean.jpg'
                        . ' Author: Sean McClean License: GNU Free Documentation License v 1.2 or later',
                ],
                'ordering' => 4,
            ],
            [
                'catid'    => $catIdsLevel5[3],
                'ordering' => 5,
            ],
            [
                'catid'    => $catIdsLevel5[3],
                'ordering' => 6,
            ],
            [
                'catid'    => $catIdsLevel4[4],
                'ordering' => 2,
            ],
            [
                'catid'    => $catIdsLevel2[0],
                'ordering' => 3,
            ],
            [
                'catid'    => $catIdsLevel2[0],
                'ordering' => 1,
            ],
            [
                'catid'    => $catIdsLevel4[2],
                'ordering' => 1,
            ],
            [
                'catid'    => $catIdsLevel2[0],
                'ordering' => 6,
                'featured' => 1,
            ],
            // Articles 50 - 59
            [
                'catid'    => $catIdsLevel4[4],
                'ordering' => 4,
            ],
            [
                'catid'    => $catIdsLevel4[0],
                'ordering' => 5,
            ],
            [
                'catid'    => $catIdsLevel2[0],
                'ordering' => 7,
            ],
            [
                'catid'    => $catIdsLevel5[1],
                'ordering' => 1,
            ],
            [
                'catid'  => $catIdsLevel4[5],
                'images' => [
                    'image_intro'            => 'images/sampledata/parks/animals/180px_wobbegong.jpg',
                    'image_intro_alt'        => 'Wobbegong',
                    'image_fulltext'         => 'images/sampledata/parks/animals/800px_wobbegong.jpg',
                    'image_fulltext_alt'     => 'Wobbegong',
                    'image_fulltext_caption' => 'Source: https://en.wikipedia.org/wiki/File:Wobbegong.jpg'
                        . ' Author: Richard Ling License: GNU Free Documentation License v 1.2 or later',
                ],
                'ordering' => 1,
            ],
            [
                'catid'    => $catIdsLevel3[3],
                'ordering' => 1,
            ],
            [
                'catid'    => $catIdsLevel5[3],
                'ordering' => 1,
            ],
            [
                'catid'    => $catIdsLevel4[0],
                'ordering' => 4,
            ],
            [
                'catid'    => $catIdsLevel5[4],
                'ordering' => 2,
            ],
            [
                'catid'    => $catIdsLevel4[4],
                'ordering' => 7,
            ],
            // Articles 60 - 69
            [
                'catid'  => $catIdsLevel4[6],
                'images' => [
                    'image_intro'            => 'images/sampledata/parks/landscape/120px_rainforest_bluemountainsnsw.jpg',
                    'float_intro'            => 'none',
                    'image_intro_alt'        => 'Rain Forest Blue Mountains',
                    'image_fulltext'         => 'images/sampledata/parks/landscape/727px_rainforest_bluemountainsnsw.jpg',
                    'image_fulltext_alt'     => 'Rain Forest Blue Mountains',
                    'image_fulltext_caption' => 'Source: https://commons.wikimedia.org/wiki/File:Rainforest,bluemountainsNSW.jpg'
                        . ' Author: Adam J.W.C. License: GNU Free Public Documentation License',
                ],
                'ordering' => 2,
            ],
            [
                'catid'  => $catIdsLevel4[6],
                'images' => [
                    'image_intro'            => 'images/sampledata/parks/landscape/180px_ormiston_pound.jpg',
                    'float_intro'            => 'none',
                    'image_intro_alt'        => 'Ormiston Pound',
                    'image_fulltext'         => 'images/sampledata/parks/landscape/800px_ormiston_pound.jpg',
                    'image_fulltext_alt'     => 'Ormiston Pound',
                    'image_fulltext_caption' => 'Source: https://commons.wikimedia.org/wiki/File:Ormiston_Pound.JPG'
                        . ' License: GNU Free Public Documentation License',
                ],
                'ordering' => 3,
            ],
            [
                'catid'    => $catIdsLevel5[1],
                'ordering' => 3,
            ],
            [
                'catid'    => $catIdsLevel2[0],
                'state'    => 2,
                'ordering' => 0,
            ],
            [
                'catid'    => $catIdsLevel4[4],
                'ordering' => 8,
            ],
            [
                'catid'    => $catIdsLevel4[4],
                'ordering' => 0,
            ],
            [
                'catid'    => $catIdsLevel5[3],
                'ordering' => 0,
            ],
            [
                'catid'    => $catIdsLevel5[0],
                'tags'     => array_map('strval', \array_slice($tagIds, 0, 3)),
                'ordering' => 0,
            ],
            [
                'catid'    => $catIdsLevel5[0],
                'ordering' => 0,
            ],
            [
                'catid'    => $catIdsLevel4[0],
                'ordering' => 8,
            ],
            // Articles 70 -
            [
                'catid'    => $catIdsLevel4[0],
                'ordering' => 9,
            ],
            [
                'catid'    => $catIdsLevel4[0],
                'ordering' => 10,
            ],
            [
                'catid'    => $catIdsLevel4[0],
                'ordering' => 11,
            ],
            // Articles 73 - 78: publishing states, the dates are relative to the installation
            [
                'catid'    => $catIdsLevel2[3],
                'ordering' => 1,
                'state'    => 0,
            ],
            [
                'catid'    => $catIdsLevel2[3],
                'ordering' => 2,
                'state'    => -2,
            ],
            [
                'catid'      => $catIdsLevel2[3],
                'ordering'   => 3,
                'publish_up' => Factory::getDate('+1 month')->toSql(),
            ],
            [
                'catid'        => $catIdsLevel2[3],
                'ordering'     => 4,
                'publish_up'   => Factory::getDate('-2 months')->toSql(),
                'publish_down' => Factory::getDate('-1 month')->toSql(),
            ],
            [
                'catid'         => $catIdsLevel2[3],
                'ordering'      => 5,
                'featured'      => 1,
                'featured_up'   => Factory::getDate('-1 day')->toSql(),
                'featured_down' => Factory::getDate('+1 month')->toSql(),
            ],
            [
                'catid'         => $catIdsLevel2[3],
                'ordering'      => 6,
                'featured'      => 1,
                'featured_up'   => Factory::getDate('-2 months')->toSql(),
                'featured_down' => Factory::getDate('-1 month')->toSql(),
            ],
            // Articles 79 - 80: recipes in the sample workflow
            [
                'catid'    => $catIdsLevel3[4],
                'ordering' => 1,
            ],
            [
                'catid'    => $catIdsLevel3[4],
                'ordering' => 2,
                'state'    => 0,
            ],
            // Articles 81 - 82: mod_articles and template positions
            [
                'catid'    => $catIdsLevel5[0],
                'ordering' => 9,
            ],
            [
                'catid'    => $catIdsLevel4[2],
                'ordering' => 1,
            ],
        ];

        // Create the articles without workflow and restore the setting afterwards
        $contentParams   = ComponentHelper::getParams('com_content');
        $workflowEnabled = $contentParams->get('workflow_enabled');
        $contentParams->set('workflow_enabled', 0);

        try {
            $ids = $this->addArticles($articles);

            $this->addArticleDetails($ids, $fieldIds['article'] ?? [], $stageIds);
        } catch (\Exception $e) {
            $response            = [];
            $response['success'] = false;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 6, $e->getMessage());

            $event->addResult($response);
            return;
        } finally {
            $contentParams->set('workflow_enabled', $workflowEnabled);
        }


        $articleNamespace = (array) $this->getApplication()->getUserState('sampledata.testing.articles');
        $this->getApplication()->setUserState('sampledata.testing.articles', array_merge($ids, $articleNamespace));

        $response            = [];
        $response['success'] = true;
        $response['message'] = $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_STEP6_SUCCESS');

        $event->addResult($response);
    }

    /**
     * Seventh step to enter the sampledata. Contacts
     *
     * @param AjaxEvent $event Event instance
     *
     * @return  void
     *
     * @since  3.8.0
     */
    public function onAjaxSampledataApplyStep7(AjaxEvent $event): void
    {
        if ($this->getApplication()->getInput()->get('type') !== $this->_name) {
            return;
        }

        if (!ComponentHelper::isEnabled('com_contact') || !$this->getApplication()->getIdentity()->authorise('core.edit', 'com_contact')) {
            $response            = [];
            $response['success'] = true;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_SKIPPED', 7, 'com_contact');

            $event->addResult($response);
            return;
        }

        $model    = $this->getApplication()->bootComponent('com_contact')->getMVCFactory()->createModel('Contact', 'Administrator', ['ignore_request' => true]);
        $access   = (int) $this->getApplication()->get('access', 1);
        $user     = $this->getApplication()->getIdentity();
        $userIds  = (array) $this->getApplication()->getUserState('sampledata.testing.users', []);
        $tagIds   = (array) $this->getApplication()->getUserState('sampledata.testing.tags', []);
        $fieldIds = (array) $this->getApplication()->getUserState('sampledata.testing.fields', []);

        // Insert first level of categories.
        $categories   = [];
        $categories[] = [
            'title'     => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CATEGORY_0_TITLE'),
            'parent_id' => 1,
        ];

        try {
            $catIdsLevel1 = $this->addCategories($categories, 'com_contact', 1);
        } catch (\Exception $e) {
            $response            = [];
            $response['success'] = false;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 7, $e->getMessage());

            $event->addResult($response);
            return;
        }

        // Insert second level of categories.
        $categories   = [];
        $categories[] = [
            'title'     => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CATEGORY_0_0_TITLE'),
            'parent_id' => $catIdsLevel1[0],
        ];
        $categories[] = [
            'title'     => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CATEGORY_0_1_TITLE'),
            'parent_id' => $catIdsLevel1[0],
        ];

        try {
            $catIdsLevel2 = $this->addCategories($categories, 'com_contact', 2);
        } catch (\Exception $e) {
            $response            = [];
            $response['success'] = false;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 7, $e->getMessage());

            $event->addResult($response);
            return;
        }

        // Insert third level of categories.
        $categories   = [];
        $categories[] = [
            'title'       => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CATEGORY_0_1_0_TITLE'),
            'description' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CATEGORY_0_1_0_DESC'),
            'parent_id'   => $catIdsLevel2[1],
        ];
        $categories[] = [
            'title'       => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CATEGORY_0_1_1_TITLE'),
            'description' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CATEGORY_0_1_1_DESC'),
            'parent_id'   => $catIdsLevel2[1],
        ];

        try {
            $catIdsLevel3 = $this->addCategories($categories, 'com_contact', 3);
        } catch (\Exception $e) {
            $response            = [];
            $response['success'] = false;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 7, $e->getMessage());

            $event->addResult($response);
            return;
        }

        // Insert fourth level of categories.
        $categories = [];

        // Categories A-Z.
        for ($i = 65; $i <= 90; $i++) {
            $categories[] = [
                'title'     => \chr($i),
                'parent_id' => $catIdsLevel3[1],
            ];
        }

        try {
            $catIdsLevel4 = $this->addCategories($categories, 'com_contact', 4);
        } catch (\Exception $e) {
            $response            = [];
            $response['success'] = false;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 7, $e->getMessage());

            $event->addResult($response);
            return;
        }

        $contacts   = [
            [
                'name'         => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_0_NAME'),
                'con_position' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_0_POSITION'),
                'address'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_0_ADDRESS'),
                'suburb'       => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_0_SUBURB'),
                'state'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_0_STATE'),
                'country'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_0_COUNTRY'),
                'postcode'     => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_0_POSTCODE'),
                'telephone'    => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_0_TELEPHONE'),
                'fax'          => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_0_FAX'),
                'misc'         => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_0_MISC'),
                'sortname1'    => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_0_SORTNAME1'),
                'sortname2'    => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_0_SORTNAME2'),
                'sortname3'    => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_0_SORTNAME3'),
                'image'        => 'images/powered_by.png',
                'email_to'     => 'email@example.com',
                'default_con'  => 1,
                'featured'     => 1,
                'catid'        => $catIdsLevel1[0],
                'user_id'      => $userIds['manager'] ?? 0,
                'params'       => [
                    'show_links' => 1,
                    'linka_name' => 'Twitter',
                    'linka'      => 'https://twitter.com/joomla',
                    'linkb_name' => 'YouTube',
                    'linkb'      => 'https://www.youtube.com/user/joomla',
                    'linkc_name' => 'Facebook',
                    'linkc'      => 'https://www.facebook.com/joomla',
                    'linkd_name' => 'LinkedIn',
                    'linkd'      => 'https://www.linkedin.com/company/joomla',
                    'linke_name' => 'Scribd',
                    'linke'      => 'https://www.scribd.com/people/view/504592-joomla',
                ],
            ],
            [
                'name'     => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_1_NAME'),
                'email_to' => 'webmaster@example.com',
                'featured' => 1,
                'catid'    => $catIdsLevel2[0],
            ],
            [
                'name'  => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_2_NAME'),
                'misc'  => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_2_MISC'),
                'catid' => $catIdsLevel3[0],
            ],
            [
                'name'  => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_3_NAME'),
                'misc'  => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_3_MISC'),
                'catid' => $catIdsLevel3[0],
            ],
            [
                'name'         => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_4_NAME'),
                'con_position' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_4_POSITION'),
                'address'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_4_ADDRESS'),
                'state'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_4_STATE'),
                'country'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_4_COUNTRY'),
                'misc'         => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_4_MISC'),
                'image'        => 'images/sampledata/fruitshop/bananas_2.jpg',
                'tags'         => array_map('strval', \array_slice($tagIds, 1, 1)),
                'catid'        => $catIdsLevel4[1],
                'params'       => [
                    'show_contact_category' => 'show_with_link',
                    'show_position'         => 1,
                    'show_state'            => 1,
                    'show_country'          => 1,
                    'show_links'            => 1,
                    'linka_name'            => 'Wikipedia: Banana English',
                    'linka'                 => 'https://en.wikipedia.org/wiki/Banana',
                    'linkb_name'            => 'Wikipedia: हिन्दी केला',
                    'linkb'                 => 'https://hi.wikipedia.org/wiki/%E0%A4%95%E0%A5%87%E0%A4%B2%E0%A4%BE',
                    'linkc_name'            => 'Wikipedia:Banana Português',
                    'linkc'                 => 'https://pt.wikipedia.org/wiki/Banana',
                    'linkd_name'            => 'Wikipedia: Банан  Русский',
                    'linkd'                 => 'https://ru.wikipedia.org/wiki/%D0%91%D0%B0%D0%BD%D0%B0%D0%BD',
                    'linke_name'            => '',
                    'linke'                 => '',
                ],
            ],
            [
                'name'         => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_5_NAME'),
                'con_position' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_5_POSITION'),
                'address'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_5_ADDRESS'),
                'state'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_5_STATE'),
                'country'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_5_COUNTRY'),
                'misc'         => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_5_MISC'),
                'image'        => 'images/sampledata/fruitshop/apple.jpg',
                'tags'         => array_map('strval', array_intersect_key($tagIds, [0 => 0, 2 => 2])),
                'catid'        => $catIdsLevel4[0],
                'params'       => [
                    'show_links' => 1,
                    'linka_name' => 'Wikipedia: Apples English',
                    'linka'      => 'https://en.wikipedia.org/wiki/Apple',
                    'linkb_name' => 'Wikipedia: Manzana Español',
                    'linkb'      => 'https://es.wikipedia.org/wiki/Manzana',
                    'linkc_name' => 'Wikipedia: 苹果 中文',
                    'linkc'      => 'https://zh.wikipedia.org/zh/苹果',
                    'linkd_name' => 'Wikipedia: Tofaa Kiswahili',
                    'linkd'      => 'https://sw.wikipedia.org/wiki/Tofaa',
                    'linke_name' => '',
                    'linke'      => '',
                ],
            ],
            [
                'name'         => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_6_NAME'),
                'con_position' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_6_POSITION'),
                'address'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_6_ADDRESS'),
                'state'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_6_STATE'),
                'country'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_6_COUNTRY'),
                'misc'         => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_6_MISC'),
                'image'        => 'images/sampledata/fruitshop/tamarind.jpg',
                'catid'        => $catIdsLevel4[19],
                'params'       => [
                    'show_links' => 1,
                    'linka_name' => 'Wikipedia: Tamarind English',
                    'linka'      => 'https://en.wikipedia.org/wiki/Tamarind',
                    'linkb_name' => 'Wikipedia: তেঁতুল  বাংলা',
                    'linkb'      => 'https://bn.wikipedia.org/wiki/তেঁতুল',
                    'linkc_name' => 'Wikipedia: Tamarinier Français',
                    'linkc'      => 'https://fr.wikipedia.org/wiki/Tamarinier',
                    'linkd_name' => 'Wikipedia:Tamaline lea faka-Tonga',
                    'linkd'      => 'https://to.wikipedia.org/wiki/Tamaline',
                    'linke_name' => '',
                    'linke'      => '',
                ],
            ],
            [
                'name'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_7_NAME'),
                'suburb'    => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_7_SUBURB'),
                'country'   => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_7_COUNTRY'),
                'address'   => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_7_ADDRESS'),
                'telephone' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_7_TELEPHONE'),
                'misc'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_7_MISC'),
                'catid'     => $catIdsLevel2[1],
            ],
            [
                'name'         => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_8_NAME'),
                'con_position' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_8_POSITION'),
                'misc'         => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTACT_CONTACT_8_MISC'),
                'catid'        => $catIdsLevel3[0],
                'published'    => 0,
            ],
        ];
        $contactIds = [];

        foreach ($contacts as $contact) {
            // Set values which are always the same.
            $contact['id']           = 0;
            $contact['access']       = $access;
            $contact['created_by']   = $user->id;
            $contact['alias']        = ApplicationHelper::stringURLSafe($contact['name']);
            $contact['published']    = $contact['published'] ?? 1;
            $contact['language']     = '*';
            $contact['associations'] = [];

            // Reset some fields if not specified.
            $fields = ['con_position', 'address', 'suburb', 'state', 'country', 'postcode', 'telephone', 'fax',
                'misc', 'sortname1', 'sortname2', 'sortname3', 'email_to', 'image', ];

            $fields[]            = 'metakey';
            $fields[]            = 'metadesc';
            $contact['metadata'] = '{}';

            foreach ($fields as $field) {
                if (!isset($contact[$field])) {
                    $contact[$field] = '';
                }
            }

            // Set featured state to published if not set.
            if (!isset($contact['featured'])) {
                $contact['featured'] = 0;
            }

            // Set state to published if not set.
            if (!isset($contact['default_con'])) {
                $contact['default_con'] = 0;
            }

            // Set params to empty if not set.
            if (!isset($contact['params'])) {
                $contact['params'] = [
                    'linka_name' => '',
                    'linka'      => '',
                    'linkb_name' => '',
                    'linkb'      => '',
                    'linkc_name' => '',
                    'linkc'      => '',
                    'linkd_name' => '',
                    'linkd'      => '',
                    'linke_name' => '',
                    'linke'      => '',
                ];
            }

            try {
                if (!$model->save($contact)) {
                    $this->getApplication()->getLanguage()->load('com_contact');
                    throw new \Exception($this->getApplication()->getLanguage()->_($model->getError()));
                }
            } catch (\Exception $e) {
                $response            = [];
                $response['success'] = false;
                $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 7, $e->getMessage());

                $event->addResult($response);
                return;
            }

            // Get ID from category we just added
            $contactIds[] = $model->getItem()->id;
        }

        if (!empty($fieldIds['contact'])) {
            $this->addFieldValues(
                $fieldIds['contact'],
                [
                    $contactIds[0] => ['text' => '+61 2 1234 5678', 'list' => '1', 'calendar' => '2015-06-01 00:00:00'],
                    $contactIds[4] => ['text' => 'Musa', 'list' => '2'],
                ]
            );
        }

        // Storing IDs in UserState for later usage.
        $this->getApplication()->setUserState('sampledata.testing.contacts', $contactIds);
        $this->getApplication()->setUserState('sampledata.testing.contacts.catids1', $catIdsLevel1);
        $this->getApplication()->setUserState('sampledata.testing.contacts.catids2', $catIdsLevel2);
        $this->getApplication()->setUserState('sampledata.testing.contacts.catids3', $catIdsLevel3);
        $this->getApplication()->setUserState('sampledata.testing.contacts.catids4', $catIdsLevel4);

        $response            = [];
        $response['success'] = true;
        $response['message'] = $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_STEP7_SUCCESS');

        $event->addResult($response);
    }

    /**
     * Eighth step to enter the sampledata. Newsfeeds
     *
     * @param AjaxEvent $event Event instance
     *
     * @return  void
     *
     * @since  3.8.0
     */
    public function onAjaxSampledataApplyStep8(AjaxEvent $event): void
    {
        if ($this->getApplication()->getInput()->get('type') !== $this->_name) {
            return;
        }

        if (!ComponentHelper::isEnabled('com_newsfeeds') || !$this->getApplication()->getIdentity()->authorise('core.edit', 'com_newsfeeds')) {
            $response            = [];
            $response['success'] = true;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_SKIPPED', 8, 'com_newsfeeds');

            $event->addResult($response);
            return;
        }

        /** @var \Joomla\Component\Newsfeeds\Administrator\Model\NewsfeedModel $model */
        $model  = $this->getApplication()->bootComponent('com_newsfeeds')->getMVCFactory()->createModel('Newsfeed', 'Administrator', ['ignore_request' => true]);
        $access = (int) $this->getApplication()->get('access', 1);
        $user   = $this->getApplication()->getIdentity();

        // Insert first level of categories.
        $categories   = [];
        $categories[] = [
            'title'     => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_NEWSFEEDS_CATEGORY_0_TITLE'),
            'parent_id' => 1,
        ];

        try {
            $catIdsLevel1 = $this->addCategories($categories, 'com_newsfeeds', 1);
            $catIdsLevel2 = $this->addCategories(
                [
                    [
                        'title'     => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_NEWSFEEDS_CATEGORY_1_TITLE'),
                        'parent_id' => $catIdsLevel1[0],
                    ],
                ],
                'com_newsfeeds',
                2
            );
        } catch (\Exception $e) {
            $response            = [];
            $response['success'] = false;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 8, $e->getMessage());

            $event->addResult($response);
            return;
        }

        $tagIds = (array) $this->getApplication()->getUserState('sampledata.testing.tags', []);

        $newsfeeds    = [
            [
                'name'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_NEWSFEEDS_NEWSFEED_0_NAME'),
                'link'        => 'https://www.joomla.org/announcements.feed?type=rss',
                'ordering'    => 1,
                'description' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_NEWSFEEDS_NEWSFEED_0_DESC'),
                'images'      => [
                    'image_first'         => 'images/joomla_black.png',
                    'float_first'         => 'right',
                    'image_first_alt'     => 'Joomla!',
                    'image_first_caption' => '',
                ],
                'tags' => array_map('strval', \array_slice($tagIds, 0, 1)),
            ],
            [
                'name'     => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_NEWSFEEDS_NEWSFEED_1_NAME'),
                'link'     => 'https://extensions.joomla.org/browse/new?format=feed&type=rss',
                'ordering' => 4,
            ],
            [
                'name'     => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_NEWSFEEDS_NEWSFEED_2_NAME'),
                'link'     => 'https://developer.joomla.org/security-centre.feed?type=rss',
                'ordering' => 2,
            ],
            [
                'name'     => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_NEWSFEEDS_NEWSFEED_3_NAME'),
                'link'     => 'https://community.joomla.org/blogs/community.feed',
                'ordering' => 1,
                'catid'    => $catIdsLevel2[0],
            ],
            [
                'name'     => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_NEWSFEEDS_NEWSFEED_4_NAME'),
                'link'     => 'https://community.joomla.org/blogs/community.feed',
                'ordering' => 2,
                'catid'    => $catIdsLevel2[0],
                'rtl'      => 2,
            ],
        ];
        $newsfeedsIds = [];

        foreach ($newsfeeds as $newsfeed) {
            // Set values which are always the same.
            $newsfeed['id']           = 0;
            $newsfeed['access']       = $access;
            $newsfeed['created_by']   = $user->id;
            $newsfeed['alias']        = ApplicationHelper::stringURLSafe($newsfeed['name']);
            $newsfeed['published']    = 1;
            $newsfeed['language']     = '*';
            $newsfeed['associations'] = [];
            $newsfeed['numarticles']  = 5;
            $newsfeed['cache_time']   = 3600;
            $newsfeed['rtl']          = $newsfeed['rtl'] ?? 0;
            $newsfeed['description']  = $newsfeed['description'] ?? '';
            $newsfeed['images']       = $newsfeed['images'] ?? '';
            $newsfeed['catid']        = $newsfeed['catid'] ?? $catIdsLevel1[0];
            $newsfeed['metakey']      = '';
            $newsfeed['metadesc']     = '';
            $newsfeed['metadata']     = '{}';
            $newsfeed['params']       = '{}';

            try {
                if (!$model->save($newsfeed)) {
                    $this->getApplication()->getLanguage()->load('com_newsfeeds');
                    throw new \Exception($this->getApplication()->getLanguage()->_($model->getError()));
                }
            } catch (\Exception $e) {
                $response            = [];
                $response['success'] = false;
                $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 8, $e->getMessage());

                $event->addResult($response);
                return;
            }

            // Get ID from category we just added
            $newsfeedsIds[] = $model->getState('newsfeed.id');
        }

        // Storing IDs in UserState for later usage.
        $this->getApplication()->setUserState('sampledata.testing.newsfeeds', $newsfeedsIds);
        $this->getApplication()->setUserState('sampledata.testing.newsfeeds.catids', $catIdsLevel1);
        $this->getApplication()->setUserState('sampledata.testing.newsfeeds.catids2', $catIdsLevel2);

        $response            = [];
        $response['success'] = true;
        $response['message'] = $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_STEP8_SUCCESS');

        $event->addResult($response);
    }

    /**
     * Ninth step to enter the sampledata. Menus
     *
     * @param AjaxEvent $event Event instance
     *
     * @return  void
     *
     * @since  3.8.0
     */
    public function onAjaxSampledataApplyStep9(AjaxEvent $event): void
    {
        if ($this->getApplication()->getInput()->get('type') !== $this->_name) {
            return;
        }

        if (!ComponentHelper::isEnabled('com_menus') || !$this->getApplication()->getIdentity()->authorise('core.edit', 'com_menus')) {
            $response            = [];
            $response['success'] = true;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_SKIPPED', 9, 'com_menus');

            $event->addResult($response);
            return;
        }

        /** @var \Joomla\Component\Menus\Administrator\Model\MenuModel $model */
        $factory   = $this->getApplication()->bootComponent('com_menus')->getMVCFactory();
        $model     = $factory->createModel('Menu', 'Administrator', ['ignore_request' => true]);
        $modelItem = $factory->createModel('Item', 'Administrator', ['ignore_request' => true]);
        $menuTypes = [];

        for ($i = 0; $i <= 6; $i++) {
            $menu = [
                'id'          => 0,
                'title'       => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_MENU_' . $i . '_TITLE'),
                'description' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_MENU_' . $i . '_DESCRIPTION'),
            ];

            // Calculate menutype.
            $menu['menutype'] = ApplicationHelper::stringURLSafe($menu['title']);

            try {
                if (!$model->save($menu)) {
                    $this->getApplication()->getLanguage()->load('com_menus');
                    throw new \Exception($this->getApplication()->getLanguage()->_($model->getError()));
                }
            } catch (\Exception $e) {
                $response            = [];
                $response['success'] = false;
                $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 9, $e->getMessage());

                $event->addResult($response);
                return;
            }

            $menuTypes[] = $menu['menutype'];
        }

        // Storing IDs in UserState for later usage.
        $this->getApplication()->setUserState('sampledata.testing.menutypes', $menuTypes);

        // Add the template styles used by some menu items.
        try {
            $styleIds = $this->addTemplateStyles();
        } catch (\Exception $e) {
            $response            = [];
            $response['success'] = false;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 9, $e->getMessage());

            $event->addResult($response);
            return;
        }

        $accessLevel = (int) $this->getApplication()->getUserState('sampledata.testing.accesslevel', $this->getApplication()->get('access', 1));

        // Get previously entered Data from UserStates
        $contactIds      = $this->getApplication()->getUserState('sampledata.testing.contacts');
        $contactCatids1  = $this->getApplication()->getUserState('sampledata.testing.contacts.catids1');
        $contactCatids3  = $this->getApplication()->getUserState('sampledata.testing.contacts.catids3');
        $articleIds      = $this->getApplication()->getUserState('sampledata.testing.articles');
        $articleCatids1  = $this->getApplication()->getUserState('sampledata.testing.articles.catids1');
        $articleCatids2  = $this->getApplication()->getUserState('sampledata.testing.articles.catids2');
        $articleCatids3  = $this->getApplication()->getUserState('sampledata.testing.articles.catids3');
        $articleCatids4  = $this->getApplication()->getUserState('sampledata.testing.articles.catids4');
        $articleCatids5  = $this->getApplication()->getUserState('sampledata.testing.articles.catids5');
        $tagIds          = $this->getApplication()->getUserState('sampledata.testing.tags');
        $newsfeedsIds    = $this->getApplication()->getUserState('sampledata.testing.newsfeeds');
        $newsfeedsCatids = $this->getApplication()->getUserState('sampledata.testing.newsfeeds.catids');

        // Unset current "Home" menuitem since we set a new one.
        $menuItemTable = $modelItem->getTable();
        $menuItemTable->load(
            [
                'home'     => 1,
                'language' => '*',
            ]
        );
        $menuItemTable->home = 0;
        $menuItemTable->store();

        // Insert User Menu Items
        $userMenuItems = [
            [
                'menutype'     => $menuTypes[0],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_0_TITLE'),
                'link'         => 'index.php?option=com_users&view=profile',
                'component_id' => ComponentHelper::getComponent('com_users')->id,
                'access'       => 2,
                'params'       => [
                    'menu_text'         => 1,
                    'show_page_heading' => 0,
                    'secure'            => 0,
                ],
            ],
            [
                'menutype'     => $menuTypes[0],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_66_TITLE'),
                'link'         => 'index.php?option=com_content&view=form&layout=edit',
                'component_id' => ComponentHelper::getComponent('com_content')->id,
                'access'       => 3,
                'params'       => [
                    'enable_category'   => 0,
                    'menu_text'         => 1,
                    'show_page_heading' => 0,
                    'secure'            => 0,
                ],
            ],
        ];

        try {
            $userMenuIds = $this->addMenuItems($userMenuItems, 1);
        } catch (\Exception $e) {
            $response            = [];
            $response['success'] = false;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 9, $e->getMessage());

            $event->addResult($response);
            return;
        }

        // Insert Park Menu Items
        $parkMenuItems = [
            [
                'menutype'          => $menuTypes[3],
                'title'             => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_4_TITLE'),
                'link'              => 'index.php?option=com_content&view=category&layout=blog&id=' . $articleCatids3[1],
                'component_id'      => ComponentHelper::getComponent('com_content')->id,
                'template_style_id' => $styleIds['parks'],
                'params'            => [
                    'show_description'       => 1,
                    'show_description_image' => 1,
                    'num_leading_articles'   => 1,
                    'num_intro_articles'     => 4,
                    'num_columns'            => 1,
                    'num_links'              => 4,
                    'show_pagination'        => 2,
                    'show_feed_link'         => 1,
                    'show_page_heading'      => 0,
                    'secure'                 => 0,
                ],
            ],
            [
                'menutype'          => $menuTypes[3],
                'title'             => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_6_TITLE'),
                'link'              => 'index.php?option=com_content&view=form&layout=edit',
                'component_id'      => ComponentHelper::getComponent('com_content')->id,
                'access'            => 3,
                'template_style_id' => $styleIds['parks'],
                'params'            => [
                    'enable_category'   => 0,
                    'show_page_heading' => 0,
                    'secure'            => 0,
                ],
            ],
            [
                'menutype'          => $menuTypes[3],
                'title'             => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_7_TITLE'),
                'link'              => 'index.php?option=com_content&view=article&id=' . $articleIds[5],
                'component_id'      => ComponentHelper::getComponent('com_content')->id,
                'template_style_id' => $styleIds['parks'],
                'params'            => [
                    'show_title'           => 0,
                    'show_category'        => 0,
                    'link_category'        => 0,
                    'show_author'          => 0,
                    'show_create_date'     => 0,
                    'show_modify_date'     => 0,
                    'show_publish_date'    => 0,
                    'show_item_navigation' => 0,
                    'show_hits'            => 0,
                    'show_page_heading'    => 0,
                    'secure'               => 0,
                ],
            ],
            [
                'menutype'          => $menuTypes[3],
                'title'             => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_8_TITLE'),
                'link'              => 'index.php?option=com_content&view=categories&id=' . $articleCatids3[2],
                'component_id'      => ComponentHelper::getComponent('com_content')->id,
                'template_style_id' => $styleIds['parks'],
                'params'            => [
                    'show_base_description'  => 1,
                    'show_description'       => 1,
                    'show_description_image' => 1,
                    'maxLevel'               => -1,
                    'num_leading_articles'   => 1,
                    'num_intro_articles'     => 4,
                    'num_links'              => 4,
                    'show_page_heading'      => 0,
                    'secure'                 => 0,
                ],
                'children' => [
                    [
                        'menutype'          => $menuTypes[3],
                        'title'             => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_8_1_TITLE'),
                        'link'              => 'index.php?option=com_content&view=category&layout=blog&id=' . $articleCatids4[5],
                        'component_id'      => ComponentHelper::getComponent('com_content')->id,
                        'template_style_id' => $styleIds['parks'],
                        'params'            => [
                            'show_description'       => 1,
                            'show_description_image' => 0,
                            'num_leading_articles'   => 0,
                            'num_intro_articles'     => 6,
                            'num_columns'            => 2,
                            'num_links'              => 4,
                            'multi_column_order'     => 1,
                            'show_pagination'        => 2,
                            'show_intro'             => 0,
                            'show_category'          => 1,
                            'link_category'          => 1,
                            'show_author'            => 0,
                            'show_create_date'       => 0,
                            'show_modify_date'       => 0,
                            'show_publish_date'      => 0,
                            'show_item_navigation'   => 1,
                            'show_feed_link'         => 1,
                            'show_page_heading'      => 0,
                            'secure'                 => 0,
                        ],
                    ],
                    [
                        'menutype'          => $menuTypes[3],
                        'title'             => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_8_2_TITLE'),
                        'link'              => 'index.php?option=com_content&view=category&layout=blog&id=' . $articleCatids4[6],
                        'component_id'      => ComponentHelper::getComponent('com_content')->id,
                        'template_style_id' => $styleIds['parks'],
                        'params'            => [
                            'show_description'       => 0,
                            'show_description_image' => 0,
                            'num_leading_articles'   => 0,
                            'num_intro_articles'     => 4,
                            'num_columns'            => 2,
                            'num_links'              => 4,
                            'multi_column_order'     => 1,
                            'show_pagination'        => 2,
                            'show_intro'             => 0,
                            'show_category'          => 1,
                            'show_parent_category'   => 0,
                            'link_parent_category'   => 0,
                            'show_author'            => 0,
                            'link_author'            => 0,
                            'show_create_date'       => 0,
                            'show_modify_date'       => 0,
                            'show_publish_date'      => 0,
                            'show_item_navigation'   => 1,
                            'show_readmore'          => 1,
                            'show_hits'              => 0,
                            'show_feed_link'         => 1,
                            'show_page_heading'      => 0,
                            'secure'                 => 0,
                        ],
                    ],
                ],
            ],
        ];

        try {
            $parkMenuIds = $this->addMenuItems($parkMenuItems, 1);
        } catch (\Exception $e) {
            $response            = [];
            $response['success'] = false;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 9, $e->getMessage());

            $event->addResult($response);
            return;
        }

        // Insert Fruitshop Menu Items
        $fruitshopMenuItems = [
            [
                'menutype'          => $menuTypes[5],
                'title'             => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_56_TITLE'),
                'link'              => 'index.php?option=com_content&view=article&id=' . $articleIds[19],
                'component_id'      => ComponentHelper::getComponent('com_content')->id,
                'template_style_id' => $styleIds['fruitshop'],
                'params'            => [
                    'show_title'           => 0,
                    'link_titles'          => 0,
                    'show_intro'           => 1,
                    'show_category'        => 0,
                    'link_category'        => 0,
                    'show_author'          => 0,
                    'show_create_date'     => 0,
                    'show_modify_date'     => 0,
                    'show_publish_date'    => 0,
                    'show_item_navigation' => 0,
                    'show_hits'            => 0,
                    'menu_text'            => 1,
                    'show_page_heading'    => 0,
                    'secure'               => 0,
                ],
            ],
            [
                'menutype'          => $menuTypes[5],
                'title'             => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_55_TITLE'),
                'link'              => 'index.php?option=com_contact&view=categories&id=' . $contactCatids3[1],
                'component_id'      => ComponentHelper::getComponent('com_contact')->id,
                'template_style_id' => $styleIds['fruitshop'],
                'params'            => [
                    'show_base_description'   => 1,
                    'show_description'        => 1,
                    'show_description_image'  => 1,
                    'maxLevel'                => -1,
                    'show_empty_categories'   => 1,
                    'show_headings'           => 0,
                    'show_email_headings'     => 0,
                    'show_telephone_headings' => 0,
                    'show_mobile_headings'    => 0,
                    'show_fax_headings'       => 0,
                    'show_suburb_headings'    => 0,
                    'show_links'              => 1,
                    'menu_text'               => 1,
                    'show_page_heading'       => 0,
                    'pageclass_sfx'           => ' categories-listalphabet',
                    'secure'                  => 0,
                ],
            ],
            [
                'menutype'          => $menuTypes[5],
                'title'             => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_57_TITLE'),
                'link'              => 'index.php?option=com_contact&view=category&id=' . $contactCatids3[0],
                'component_id'      => ComponentHelper::getComponent('com_contact')->id,
                'template_style_id' => $styleIds['fruitshop'],
                'params'            => [
                    'maxLevel'          => -1,
                    'show_headings'     => 0,
                    'show_links'        => 1,
                    'show_feed_link'    => 1,
                    'menu_text'         => 1,
                    'show_page_heading' => 0,
                    'secure'            => 0,
                ],
            ],
            [
                'menutype'          => $menuTypes[5],
                'title'             => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_58_TITLE'),
                'link'              => 'index.php?option=com_content&view=category&layout=blog&id=' . $articleCatids3[3],
                'component_id'      => ComponentHelper::getComponent('com_content')->id,
                'template_style_id' => $styleIds['fruitshop'],
                'params'            => [
                    'layout_type'          => 'blog',
                    'show_category_title'  => 1,
                    'show_description'     => 1,
                    'maxLevel'             => 0,
                    'num_leading_articles' => 5,
                    'num_intro_articles'   => 0,
                    'num_columns'          => 1,
                    'num_links'            => 4,
                    'orderby_sec'          => 'alpha',
                    'show_title'           => 1,
                    'link_titles'          => 1,
                    'show_intro'           => 1,
                    'show_category'        => 0,
                    'show_parent_category' => 0,
                    'link_parent_category' => 0,
                    'show_author'          => 0,
                    'show_publish_date'    => 0,
                    'show_hits'            => 0,
                    'menu_text'            => 1,
                    'show_page_heading'    => 0,
                    'secure'               => 0,
                ],
            ],
            [
                'menutype'          => $menuTypes[5],
                'title'             => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_59_TITLE'),
                'link'              => 'index.php?option=com_users&view=login',
                'component_id'      => ComponentHelper::getComponent('com_users')->id,
                'template_style_id' => $styleIds['fruitshop'],
                'params'            => [
                    'logindescription_show'  => 1,
                    'logoutdescription_show' => 1,
                    'menu_text'              => 1,
                    'show_page_heading'      => 0,
                    'secure'                 => 0,
                ],
            ],
            [
                'menutype'          => $menuTypes[5],
                'title'             => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_60_TITLE'),
                'link'              => 'index.php?option=com_content&view=article&id=' . $articleIds[12],
                'component_id'      => ComponentHelper::getComponent('com_content')->id,
                'template_style_id' => $styleIds['fruitshop'],
                'params'            => [
                    'menu_text'         => 1,
                    'show_page_heading' => 0,
                    'secure'            => 0,
                ],
            ],
            [
                'menutype'          => $menuTypes[5],
                'title'             => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_69_TITLE'),
                'link'              => 'index.php?option=com_content&view=form&layout=edit',
                'component_id'      => ComponentHelper::getComponent('com_content')->id,
                'access'            => $accessLevel,
                'template_style_id' => $styleIds['fruitshop'],
                'params'            => [
                    'enable_category'   => 0,
                    'catid'             => $articleCatids3[4],
                    'menu_text'         => 1,
                    'show_page_heading' => 1,
                    'secure'            => 0,
                ],
            ],
            [
                'menutype'          => $menuTypes[5],
                'title'             => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_70_TITLE'),
                'link'              => 'index.php?option=com_content&view=category&id=' . $articleCatids3[4],
                'component_id'      => ComponentHelper::getComponent('com_content')->id,
                'template_style_id' => $styleIds['fruitshop'],
                'params'            => [
                    'show_category_title'   => 1,
                    'show_description'      => 1,
                    'maxLevel'              => 0,
                    'show_empty_categories' => 0,
                    'display_num'           => 10,
                    'menu_text'             => 1,
                    'show_page_heading'     => 0,
                    'secure'                => 0,
                ],
            ],
        ];

        try {
            $fruitshopMenuIds = $this->addMenuItems($fruitshopMenuItems, 1);
        } catch (\Exception $e) {
            $response            = [];
            $response['success'] = false;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 9, $e->getMessage());

            $event->addResult($response);
            return;
        }

        // Insert Frontend Views & Modules Menu Items
        try {
            $frontendMenuIds = $this->addFrontendViewsMenu($menuTypes);
        } catch (\Exception $e) {
            $response            = [];
            $response['success'] = false;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 9, $e->getMessage());

            $event->addResult($response);
            return;
        }

        $this->getApplication()->setUserState('sampledata.testing.menu_module_mapping', $this->menuModuleMapping);

        // Insert About Joomla Menu Items
        $aboutMenuItems = [
            [
                'menutype'     => $menuTypes[2],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_27_TITLE'),
                'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[52],
                'component_id' => ComponentHelper::getComponent('com_content')->id,
                'params'       => [
                    'show_title'           => 1,
                    'link_titles'          => 0,
                    'show_intro'           => 1,
                    'show_category'        => 0,
                    'show_parent_category' => 0,
                    'show_author'          => 0,
                    'show_create_date'     => 0,
                    'show_modify_date'     => 0,
                    'show_publish_date'    => 0,
                    'show_item_navigation' => 0,
                    'show_hits'            => 0,
                    'show_noauth'          => 0,
                    'show_page_heading'    => 0,
                    'secure'               => 0,
                ],
                'children' => [
                    [
                        'menutype'     => $menuTypes[2],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_27_0_TITLE'),
                        'link'         => 'index.php?option=com_content&view=categories&id=' . $articleCatids3[0],
                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                        'params'       => [
                            'show_base_description'     => 1,
                            'maxLevelcat'               => 1,
                            'show_empty_categories_cat' => 1,
                            'show_subcat_desc_cat'      => 1,
                            'show_cat_num_articles_cat' => 0,
                            'show_description'          => 1,
                            'show_description_image'    => 1,
                            'maxLevel'                  => 1,
                            'show_empty_categories'     => 1,
                            'num_leading_articles'      => 1,
                            'num_intro_articles'        => 4,
                            'num_links'                 => 4,
                            'secure'                    => 0,
                        ],
                        'children' => [
                            [
                                'menutype'     => $menuTypes[2],
                                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_27_0_0_TITLE'),
                                'link'         => 'index.php?option=com_content&view=category&id=' . $articleCatids4[2],
                                'component_id' => ComponentHelper::getComponent('com_content')->id,
                                'params'       => [
                                    'show_description'      => 1,
                                    'maxLevel'              => 2,
                                    'show_empty_categories' => 1,
                                    'show_no_articles'      => '0',
                                    'show_subcat_desc'      => 1,
                                    'show_pagination_limit' => '0',
                                    'filter_field'          => 'hide',
                                    'show_headings'         => '0',
                                    'list_show_date'        => '0',
                                    'list_show_hits'        => '0',
                                    'list_show_author'      => '0',
                                    'show_pagination'       => '0',
                                    'show_title'            => 1,
                                    'link_titles'           => 1,
                                    'menu_text'             => 1,
                                    'page_title'            => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_27_0_0_TITLE'),
                                    'show_page_heading'     => 0,
                                    'secure'                => 0,
                                ],
                                'children' => [
                                    [
                                        'menutype'     => $menuTypes[2],
                                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_27_0_0_7_TITLE'),
                                        'link'         => 'index.php?option=com_content&view=category&layout=blog&id=' . $articleCatids5[6],
                                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                                        'params'       => [
                                            'show_description'     => 1,
                                            'num_leading_articles' => 1,
                                            'num_intro_articles'   => 4,
                                            'num_columns'          => 2,
                                            'num_links'            => 4,
                                            'show_page_heading'    => 0,
                                            'secure'               => 0,
                                        ],
                                        'children' => [
                                            [
                                                'menutype'          => $menuTypes[2],
                                                'title'             => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_27_0_0_7_2_TITLE'),
                                                'link'              => 'index.php?option=com_content&view=article&id=' . $articleIds[48],
                                                'component_id'      => ComponentHelper::getComponent('com_content')->id,
                                                'template_style_id' => $styleIds['alternative'],
                                                'params'            => [
                                                    'show_page_heading' => 0,
                                                    'secure'            => 0,
                                                ],
                                            ],
                                            [
                                                'menutype'          => $menuTypes[2],
                                                'title'             => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_27_0_0_7_3_TITLE'),
                                                'link'              => 'index.php?option=com_content&view=featured',
                                                'component_id'      => ComponentHelper::getComponent('com_content')->id,
                                                'template_style_id' => $styleIds['alternative'],
                                                'params'            => [
                                                    'num_leading_articles' => 1,
                                                    'num_intro_articles'   => 3,
                                                    'num_columns'          => 3,
                                                    'num_links'            => 0,
                                                    'multi_column_order'   => 1,
                                                    'orderby_sec'          => 'front',
                                                    'show_pagination'      => 2,
                                                    'show_feed_link'       => 1,
                                                    'show_page_heading'    => 0,
                                                    'secure'               => 0,
                                                ],

                                            ],
                                        ],
                                    ],
                                    [
                                        'menutype'     => $menuTypes[2],
                                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_27_0_0_8_TITLE'),
                                        'link'         => 'index.php?option=com_content&view=category&layout=blog&id=' . $articleCatids5[5],
                                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                                        'params'       => [
                                            'show_description'     => 1,
                                            'num_leading_articles' => 2,
                                            'num_intro_articles'   => 4,
                                            'num_columns'          => 2,
                                            'num_links'            => 4,
                                            'show_page_heading'    => 0,
                                            'secure'               => 0,
                                        ],
                                        'children' => [
                                            [
                                                'menutype'          => $menuTypes[2],
                                                'title'             => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_27_0_0_8_0_TITLE'),
                                                'link'              => 'index.php?option=com_content&view=article&id=' . $articleIds[48],
                                                'component_id'      => ComponentHelper::getComponent('com_content')->id,
                                                'template_style_id' => $styleIds['fluid'],
                                                'params'            => [
                                                    'show_page_heading' => 0,
                                                    'secure'            => 0,
                                                ],
                                            ],
                                            [
                                                'menutype'          => $menuTypes[2],
                                                'title'             => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_27_0_0_8_1_TITLE'),
                                                'link'              => 'index.php?option=com_content&view=featured',
                                                'component_id'      => ComponentHelper::getComponent('com_content')->id,
                                                'template_style_id' => $styleIds['fluid'],
                                                'params'            => [
                                                    'num_leading_articles' => 1,
                                                    'num_intro_articles'   => 3,
                                                    'num_columns'          => 3,
                                                    'num_links'            => 0,
                                                    'multi_column_order'   => 1,
                                                    'orderby_sec'          => 'front',
                                                    'show_pagination'      => 2,
                                                    'show_feed_link'       => 1,
                                                    'show_page_heading'    => 0,
                                                    'secure'               => 0,
                                                ],
                                            ],
                                        ],
                                    ],
                                    [
                                        'menutype'     => $menuTypes[2],
                                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_27_0_0_9_TITLE'),
                                        'link'         => 'index.php?option=com_content&view=category&layout=blog&id=' . $articleCatids5[7],
                                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                                        'params'       => [
                                            'show_description'     => 1,
                                            'num_leading_articles' => 1,
                                            'num_intro_articles'   => 4,
                                            'num_columns'          => 2,
                                            'num_links'            => 4,
                                            'show_page_heading'    => 1,
                                            'secure'               => 0,
                                        ],
                                        'children' => [
                                            [
                                                'menutype'          => $menuTypes[2],
                                                'title'             => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_27_0_0_9_4_TITLE'),
                                                'link'              => 'index.php?option=com_content&view=article&id=' . $articleIds[48],
                                                'component_id'      => ComponentHelper::getComponent('com_content')->id,
                                                'template_style_id' => $styleIds['fruitshop'],
                                                'params'            => [
                                                    'show_page_heading' => 1,
                                                    'secure'            => 0,
                                                ],
                                            ],
                                            [
                                                'menutype'          => $menuTypes[2],
                                                'title'             => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_27_0_0_9_5_TITLE'),
                                                'link'              => 'index.php?option=com_content&view=featured',
                                                'component_id'      => ComponentHelper::getComponent('com_content')->id,
                                                'template_style_id' => $styleIds['fruitshop'],
                                                'params'            => [
                                                    'num_leading_articles' => 1,
                                                    'num_intro_articles'   => 3,
                                                    'num_columns'          => 3,
                                                    'num_links'            => 0,
                                                    'orderby_sec'          => 'front',
                                                    'show_page_heading'    => 1,
                                                    'secure'               => 0,
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                            [
                                'menutype'     => $menuTypes[2],
                                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_27_0_1_TITLE'),
                                'link'         => 'index.php?option=com_content&view=category&layout=blog&id=' . $articleCatids4[3],
                                'component_id' => ComponentHelper::getComponent('com_content')->id,
                                'params'       => [
                                    'show_description'       => 1,
                                    'show_description_image' => 1,
                                    'show_category_title'    => 1,
                                    'num_leading_articles'   => 1,
                                    'num_intro_articles'     => 4,
                                    'num_columns'            => 2,
                                    'num_links'              => 4,
                                    'show_page_heading'      => 0,
                                    'secure'                 => 0,
                                ],
                            ],
                            [
                                'menutype'     => $menuTypes[2],
                                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_27_0_2_TITLE'),
                                'link'         => 'index.php?option=com_content&view=category&layout=blog&id=' . $articleCatids4[4],
                                'component_id' => ComponentHelper::getComponent('com_content')->id,
                                'params'       => [
                                    'show_description'     => 1,
                                    'show_category_title'  => 1,
                                    'num_leading_articles' => 0,
                                    'num_intro_articles'   => 7,
                                    'num_columns'          => 1,
                                    'num_links'            => 0,
                                    'orderby_sec'          => 'order',
                                    'show_category'        => 0,
                                    'link_category'        => 0,
                                    'show_parent_category' => 0,
                                    'link_parent_category' => 0,
                                    'show_author'          => 0,
                                    'show_create_date'     => 0,
                                    'show_modify_date'     => 0,
                                    'show_publish_date'    => 0,
                                    'show_hits'            => 0,
                                    'show_page_heading'    => 0,
                                    'secure'               => 0,
                                ],
                                'children' => [
                                    [
                                        'menutype'     => $menuTypes[2],
                                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_27_0_2_0_TITLE'),
                                        'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[45],
                                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                                        'params'       => [
                                            'show_page_heading' => 0,
                                            'secure'            => 0,
                                        ],
                                    ],
                                    [
                                        'menutype'     => $menuTypes[2],
                                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_27_0_2_1_TITLE'),
                                        'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[4],
                                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                                        'params'       => [
                                            'show_page_heading' => 0,
                                            'secure'            => 0,
                                        ],
                                    ],
                                    [
                                        'menutype'     => $menuTypes[2],
                                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_27_0_2_2_TITLE'),
                                        'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[59],
                                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                                        'params'       => [
                                            'show_page_heading' => 0,
                                            'secure'            => 0,
                                        ],
                                    ],
                                    [
                                        'menutype'     => $menuTypes[2],
                                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_27_0_2_3_TITLE'),
                                        'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[13],
                                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                                        'params'       => [
                                            'show_page_heading' => 0,
                                            'secure'            => 0,
                                        ],
                                    ],
                                    [
                                        'menutype'     => $menuTypes[2],
                                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_27_0_2_4_TITLE'),
                                        'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[14],
                                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                                        'params'       => [
                                            'show_page_heading' => 0,
                                            'secure'            => 0,
                                        ],
                                    ],
                                    [
                                        'menutype'     => $menuTypes[2],
                                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_27_0_2_5_TITLE'),
                                        'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[40],
                                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                                        'params'       => [
                                            'show_page_heading' => 0,
                                            'secure'            => 0,
                                        ],
                                    ],
                                    [
                                        'menutype'     => $menuTypes[2],
                                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_27_0_2_6_TITLE'),
                                        'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[50],
                                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                                        'params'       => [
                                            'show_page_heading' => 0,
                                            'secure'            => 0,
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
            [
                'menutype'     => $menuTypes[2],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_62_TITLE'),
                'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[21],
                'component_id' => ComponentHelper::getComponent('com_content')->id,
                'params'       => [
                    'show_title'           => 1,
                    'link_titles'          => 0,
                    'show_category'        => 0,
                    'show_parent_category' => 0,
                    'show_author'          => 0,
                    'show_create_date'     => 0,
                    'show_modify_date'     => 0,
                    'show_publish_date'    => 0,
                    'show_item_navigation' => 0,
                    'show_hits'            => 0,
                    'show_page_heading'    => 0,
                    'secure'               => 0,
                ],
            ],
        ];

        try {
            $aboutMenuIds = $this->addMenuItems($aboutMenuItems, 1);
        } catch (\Exception $e) {
            $response            = [];
            $response['success'] = false;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 9, $e->getMessage());

            $event->addResult($response);
            return;
        }

        // Insert Main Menu Testing Menu Items
        $mainMenuItems = [
            [
                'menutype'     => $menuTypes[4],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_3_TITLE'),
                'link'         => 'index.php?option=com_users&view=login',
                'component_id' => ComponentHelper::getComponent('com_users')->id,
                'params'       => [
                    'show_page_heading' => 0,
                    'secure'            => 0,
                ],
            ],
            [
                'menutype'     => $menuTypes[4],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_5_TITLE'),
                'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[37],
                'component_id' => ComponentHelper::getComponent('com_content')->id,
                'params'       => [
                    'show_category'        => 0,
                    'show_parent_category' => 0,
                    'show_author'          => 0,
                    'show_create_date'     => 0,
                    'show_modify_date'     => 0,
                    'show_publish_date'    => 0,
                    'show_item_navigation' => 0,
                    'show_hits'            => 0,
                    'show_page_heading'    => 0,
                    'secure'               => 0,
                ],
                'children' => [
                    [
                        'menutype'     => $menuTypes[4],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_102_TITLE'),
                        'link'         => 'index.php?Itemid=',
                        'type'         => 'alias',
                        'component_id' => 0,
                        'params'       => [
                            'aliasoptions' => $parkMenuIds[0],
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[4],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_104_TITLE'),
                        'link'         => 'index.php?Itemid=',
                        'type'         => 'alias',
                        'component_id' => 0,
                        'params'       => [
                            'aliasoptions' => $fruitshopMenuIds[0],
                        ],
                    ],
                ],
            ],
            [
                'menutype'     => $menuTypes[4],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_61_TITLE'),
                'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[23],
                'component_id' => ComponentHelper::getComponent('com_content')->id,
                'params'       => [
                    'show_title'           => 1,
                    'show_category'        => 0,
                    'link_category'        => 0,
                    'show_parent_category' => 0,
                    'link_parent_category' => 0,
                    'show_author'          => 0,
                    'link_author'          => 0,
                    'show_create_date'     => 0,
                    'show_modify_date'     => 0,
                    'show_publish_date'    => 0,
                    'show_item_navigation' => 0,
                    'show_hits'            => 0,
                    'menu_text'            => 1,
                    'show_page_heading'    => 0,
                    'secure'               => 0,
                ],
                'home' => 1,
            ],
            [
                'menutype'     => $menuTypes[4],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_65_TITLE'),
                'link'         => 'administrator',
                'type'         => 'url',
                'component_id' => 0,
                'params'       => [],
            ],
        ];

        try {
            $mainMenuIds = $this->addMenuItems($mainMenuItems, 1);
        } catch (\Exception $e) {
            $response            = [];
            $response['success'] = false;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 9, $e->getMessage());

            $event->addResult($response);
            return;
        }

        // Insert Top Menu Items
        $topMenuItems = [
            [
                'menutype'     => $menuTypes[1],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_1_TITLE'),
                'link'         => 'https://joomla.org',
                'type'         => 'url',
                'component_id' => 0,
            ],
            [
                'menutype'     => $menuTypes[1],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_100_TITLE'),
                'link'         => 'index.php?Itemid=',
                'type'         => 'alias',
                'component_id' => 0,
                'params'       => [
                    'aliasoptions' => $mainMenuIds[1],
                ],
            ],
            [
                'menutype'     => $menuTypes[1],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_101_TITLE'),
                'link'         => 'index.php?Itemid=',
                'type'         => 'alias',
                'component_id' => 0,
                'params'       => [
                    'aliasoptions' => end($aboutMenuIds),
                ],
            ],
            [
                'menutype'     => $menuTypes[1],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_102_TITLE'),
                'link'         => 'index.php?Itemid=',
                'type'         => 'alias',
                'component_id' => 0,
                'params'       => [
                    'aliasoptions' => $parkMenuIds[0],
                    'menu_text'    => 1,
                ],
            ],
            [
                'menutype'     => $menuTypes[1],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_103_TITLE'),
                'link'         => 'index.php?Itemid=',
                'type'         => 'alias',
                'component_id' => 0,
                'params'       => [
                    'aliasoptions' => $fruitshopMenuIds[0],
                    'menu_text'    => 1,
                ],
            ],
        ];

        try {
            $topMenuIds = $this->addMenuItems($topMenuItems, 1);
        } catch (\Exception $e) {
            $response            = [];
            $response['success'] = false;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 9, $e->getMessage());

            $event->addResult($response);
            return;
        }

        $this->getApplication()->setUserState('sampledata.testing.menus.user', $userMenuIds);
        $this->getApplication()->setUserState('sampledata.testing.menus.park', $parkMenuIds);
        $this->getApplication()->setUserState('sampledata.testing.menus.fruitshop', $fruitshopMenuIds);
        $this->getApplication()->setUserState('sampledata.testing.menus.frontend', $frontendMenuIds);
        $this->getApplication()->setUserState('sampledata.testing.menus.about', $aboutMenuIds);
        $this->getApplication()->setUserState('sampledata.testing.menus.main', $mainMenuIds);
        $this->getApplication()->setUserState('sampledata.testing.menus.top', $topMenuIds);

        $response            = [];
        $response['success'] = true;
        $response['message'] = $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_STEP9_SUCCESS');

        $event->addResult($response);
    }

    protected function addFrontendViewsMenu($menuTypes)
    {
        // Get previously entered Data from UserStates
        $contactIds      = $this->getApplication()->getUserState('sampledata.testing.contacts');
        $contactCatids1  = $this->getApplication()->getUserState('sampledata.testing.contacts.catids1');
        $contactCatids3  = $this->getApplication()->getUserState('sampledata.testing.contacts.catids3');
        $articleIds      = $this->getApplication()->getUserState('sampledata.testing.articles');
        $articleCatids1  = $this->getApplication()->getUserState('sampledata.testing.articles.catids1');
        $articleCatids2  = $this->getApplication()->getUserState('sampledata.testing.articles.catids2');
        $articleCatids3  = $this->getApplication()->getUserState('sampledata.testing.articles.catids3');
        $articleCatids4  = $this->getApplication()->getUserState('sampledata.testing.articles.catids4');
        $articleCatids5  = $this->getApplication()->getUserState('sampledata.testing.articles.catids5');
        $tagIds          = $this->getApplication()->getUserState('sampledata.testing.tags');
        $newsfeedsIds    = $this->getApplication()->getUserState('sampledata.testing.newsfeeds');
        $newsfeedsCatids = $this->getApplication()->getUserState('sampledata.testing.newsfeeds.catids');

        $menuItems = [
            // com_config
            [
                'menutype'     => $menuTypes[6],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_105_TITLE'),
                'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[69],
                'component_id' => ComponentHelper::getComponent('com_content')->id,
                'params'       => [
                    'show_page_heading' => 0,
                    'secure'            => 0,
                ],
                'children' => [
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_78_TITLE'),
                        'link'         => 'index.php?option=com_config&view=config',
                        'component_id' => ComponentHelper::getComponent('com_config')->id,
                        'access'       => 6,
                        'params'       => [
                            'menu_text'         => 1,
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_79_TITLE'),
                        'link'         => 'index.php?option=com_config&view=templates',
                        'component_id' => ComponentHelper::getComponent('com_config')->id,
                        'access'       => 6,
                        'params'       => [
                            'menu_text'         => 1,
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                    ],
                ],
            ],

            // com_contact
            [
                'menutype'     => $menuTypes[6],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_22_TITLE'),
                'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[8],
                'component_id' => ComponentHelper::getComponent('com_content')->id,
                'params'       => [
                    'show_page_heading' => 0,
                    'secure'            => 0,
                ],
                'children' => [
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_2_TITLE'),
                        'link'         => 'index.php?option=com_contact&view=contact&id=' . $contactIds[0],
                        'component_id' => ComponentHelper::getComponent('com_contact')->id,
                        'params'       => [
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_9_TITLE'),
                        'link'         => 'index.php?option=com_contact&view=categories&id=' . $contactCatids1[0],
                        'component_id' => ComponentHelper::getComponent('com_contact')->id,
                        'params'       => [
                            'maxLevel'          => -1,
                            'show_links'        => 1,
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_25_TITLE'),
                        'link'         => 'index.php?option=com_contact&view=category&id=' . $contactCatids3[0],
                        'component_id' => ComponentHelper::getComponent('com_contact')->id,
                        'params'       => [
                            'maxLevel'          => -1,
                            'display_num'       => 20,
                            'show_links'        => 1,
                            'show_feed_link'    => 1,
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_67_TITLE'),
                        'link'         => 'index.php?option=com_contact&view=featured',
                        'component_id' => ComponentHelper::getComponent('com_contact')->id,
                        'params'       => [
                            'maxLevel'          => -1,
                            'show_links'        => 1,
                            'show_page_heading' => 1,
                            'secure'            => 0,
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_113_TITLE'),
                        'link'         => 'index.php?option=com_contact&view=form&layout=edit',
                        'component_id' => ComponentHelper::getComponent('com_contact')->id,
                        'access'       => 2,
                        'params'       => [
                            'show_page_heading' => 1,
                            'secure'            => 0,
                        ],
                    ],
                ],
            ],

            // com_content
            [
                'menutype'     => $menuTypes[6],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_20_TITLE'),
                'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[9],
                'component_id' => ComponentHelper::getComponent('com_content')->id,
                'params'       => [
                    'show_page_heading' => 0,
                    'secure'            => 0,
                ],
                'children' => [
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_14_TITLE'),
                        'link'         => 'index.php?option=com_content&view=archive',
                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                        'params'       => [
                            'show_category'     => 1,
                            'link_category'     => 1,
                            'show_title'        => 1,
                            'link_titles'       => 1,
                            'show_intro'        => 1,
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_15_TITLE'),
                        'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[5],
                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                        'params'       => [
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_16_TITLE'),
                        'link'         => 'index.php?option=com_content&view=category&layout=blog&id=' . $articleCatids3[1],
                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                        'params'       => [
                            'show_description'       => 0,
                            'show_description_image' => 0,
                            'num_leading_articles'   => 1,
                            'num_intro_articles'     => 4,
                            'num_columns'            => 2,
                            'num_links'              => 4,
                            'show_pagination'        => 2,
                            'show_feed_link'         => 1,
                            'show_page_heading'      => 0,
                            'secure'                 => 0,
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_17_TITLE'),
                        'link'         => 'index.php?option=com_content&view=category&id=' . $articleCatids2[0],
                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                        'params'       => [
                            'orderby_sec'       => 'alpha',
                            'display_num'       => 10,
                            'menu_text'         => 1,
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_18_TITLE'),
                        'link'         => 'index.php?option=com_content&view=featured',
                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                        'params'       => [
                            'num_leading_articles' => 1,
                            'num_intro_articles'   => 4,
                            'num_columns'          => 2,
                            'num_links'            => 4,
                            'multi_column_order'   => 1,
                            'orderby_sec'          => 'front',
                            'show_pagination'      => 2,
                            'show_feed_link'       => 1,
                            'show_page_heading'    => 0,
                            'secure'               => 0,
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_19_TITLE'),
                        'link'         => 'index.php?option=com_content&view=form&layout=edit',
                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                        'access'       => 3,
                        'params'       => [
                            'enable_category'   => 0,
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_24_TITLE'),
                        'link'         => 'index.php?option=com_content&view=categories&id=' . $articleCatids1[0],
                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                        'params'       => [
                            'maxLevel'             => -1,
                            'num_leading_articles' => 1,
                            'num_intro_articles'   => 4,
                            'num_links'            => 4,
                            'show_page_heading'    => 0,
                            'secure'               => 0,
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_30_TITLE'),
                        'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[29],
                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                        'params'       => [
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                        'sampledata_module' => 'mod_articles_popular',
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_36_TITLE'),
                        'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[30],
                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                        'params'       => [
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                        'sampledata_module' => 'mod_articles_news',
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_37_TITLE'),
                        'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[26],
                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                        'params'       => [
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                        'sampledata_module' => 'mod_articles_latest',
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_42_TITLE'),
                        'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[1],
                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                        'params'       => [
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                        'sampledata_module' => 'mod_articles_archive',
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_43_TITLE'),
                        'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[36],
                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                        'params'       => [
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                        'sampledata_module' => 'mod_related_items',
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_63_TITLE'),
                        'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[2],
                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                        'params'       => [
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                        'sampledata_module' => 'mod_articles_categories',
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_68_TITLE'),
                        'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[3],
                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                        'params'       => [
                            'show_page_heading' => 1,
                            'secure'            => 0,
                        ],
                        'sampledata_module' => 'mod_articles_category',
                    ],
                ],
            ],

            // com_finder
            [
                'menutype'     => $menuTypes[6],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_26_TITLE'),
                'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[38],
                'component_id' => ComponentHelper::getComponent('com_content')->id,
                'params'       => [
                    'menu_text'         => 1,
                    'show_page_heading' => 0,
                    'secure'            => 0,
                ],
                'children' => [
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_71_TITLE'),
                        'link'         => 'index.php?option=com_finder&view=search&q=&f=',
                        'component_id' => ComponentHelper::getComponent('com_finder')->id,
                        'params'       => [
                            'description_length' => 255,
                            'allow_empty_query'  => 0,
                            'show_feed_link'     => 0,
                            'menu_text'          => 1,
                            'show_page_heading'  => 0,
                            'secure'             => 0,
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_72_TITLE'),
                        'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[66],
                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                        'params'       => [
                            'menu_text'         => 1,
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                        'sampledata_module' => 'mod_finder',
                    ],
                ],
            ],

            // com_newsfeeds
            [
                'menutype'     => $menuTypes[6],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_21_TITLE'),
                'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[57],
                'component_id' => ComponentHelper::getComponent('com_content')->id,
                'params'       => [
                    'show_page_heading' => 1,
                    'page_title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_21_PARAM_PAGE_TITLE'),
                    'secure'            => 0,
                ],
                'children' => [
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_10_TITLE'),
                        'link'         => 'index.php?option=com_newsfeeds&view=categories&id=0',
                        'component_id' => ComponentHelper::getComponent('com_newsfeeds')->id,
                        'params'       => [
                            'show_base_description'  => 1,
                            'categories_description' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_10_PARAM_CATEGORIES_DESCRIPTION'),
                            'maxLevel'               => -1,
                            'show_empty_categories'  => 1,
                            'show_description'       => 1,
                            'show_description_image' => 1,
                            'show_cat_items_cat'     => 1,
                            'feed_character_count'   => 0,
                            'show_page_heading'      => 0,
                            'secure'                 => 0,
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_11_TITLE'),
                        'link'         => 'index.php?option=com_newsfeeds&view=category&id=' . $newsfeedsCatids[0],
                        'component_id' => ComponentHelper::getComponent('com_newsfeeds')->id,
                        'params'       => [
                            'maxLevel'             => -1,
                            'feed_character_count' => 0,
                            'show_page_heading'    => 0,
                            'secure'               => 0,
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_12_TITLE'),
                        'link'         => 'index.php?option=com_newsfeeds&view=newsfeed&id=' . $newsfeedsIds[0],
                        'component_id' => ComponentHelper::getComponent('com_newsfeeds')->id,
                        'params'       => [
                            'feed_character_count' => 0,
                            'show_page_heading'    => 0,
                            'secure'               => 0,
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_38_TITLE'),
                        'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[44],
                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                        'params'       => [
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                        'sampledata_module' => 'mod_syndicate',
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_50_TITLE'),
                        'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[15],
                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                        'params'       => [
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                        'sampledata_module' => 'mod_feed',
                    ],
                ],
            ],
            // com_privacy
            [
                'menutype'     => $menuTypes[6],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_109_TITLE'),
                'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[72],
                'component_id' => ComponentHelper::getComponent('com_content')->id,
                'params'       => [
                    'show_page_heading' => 1,
                    'secure'            => 0,
                ],
                'children' => [
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_110_TITLE'),
                        'link'         => 'index.php?option=com_privacy&view=confirm',
                        'component_id' => ComponentHelper::getComponent('com_privacy')->id,
                        'params'       => [
                            'menu_text'         => 1,
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_111_TITLE'),
                        'link'         => 'index.php?option=com_privacy&view=remind',
                        'component_id' => ComponentHelper::getComponent('com_privacy')->id,
                        'params'       => [
                            'menu_text'         => 1,
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_112_TITLE'),
                        'link'         => 'index.php?option=com_privacy&view=request',
                        'component_id' => ComponentHelper::getComponent('com_privacy')->id,
                        'params'       => [
                            'menu_text'         => 1,
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                    ],
                ],
            ],

            //com_tags
            [
                'menutype'     => $menuTypes[6],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_106_TITLE'),
                'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[70],
                'component_id' => ComponentHelper::getComponent('com_content')->id,
                'params'       => [
                    'show_page_heading' => 1,
                    'secure'            => 0,
                ],
                'children' => [
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_75_TITLE'),
                        'link'         => 'index.php?option=com_tags&view=tag&layout=list&id[0]=' . $tagIds[2],
                        'component_id' => ComponentHelper::getComponent('com_tags')->id,
                        'params'       => [
                            'menu_text'         => 1,
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_76_TITLE'),
                        'link'         => 'index.php?option=com_tags&view=tag&id[0]=' . $tagIds[1],
                        'component_id' => ComponentHelper::getComponent('com_tags')->id,
                        'params'       => [
                            'menu_text'         => 1,
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_77_TITLE'),
                        'link'         => 'index.php?option=com_tags&view=tags',
                        'component_id' => ComponentHelper::getComponent('com_tags')->id,
                        'params'       => [
                            'tag_columns'                     => 4,
                            'all_tags_tag_maximum_characters' => 0,
                            'maximum'                         => 200,
                            'menu_text'                       => 1,
                            'show_page_heading'               => 0,
                            'secure'                          => 0,
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_73_TITLE'),
                        'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[67],
                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                        'params'       => [
                            'menu_text'         => 1,
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                        'sampledata_module' => 'mod_tags_similar',
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_74_TITLE'),
                        'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[68],
                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                        'params'       => [
                            'menu_text'         => 1,
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                        'sampledata_module' => 'mod_tags_popular',
                    ],
                ],
            ],

            // com_users
            [
                'menutype'     => $menuTypes[6],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_23_TITLE'),
                'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[51],
                'component_id' => ComponentHelper::getComponent('com_content')->id,
                'params'       => [
                    'show_page_heading' => 0,
                    'secure'            => 0,
                ],
                'children' => [
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_44_TITLE'),
                        'link'         => 'index.php?option=com_users&view=login',
                        'component_id' => ComponentHelper::getComponent('com_users')->id,
                        'params'       => [
                            'logindescription_show'  => 1,
                            'logoutdescription_show' => 1,
                            'show_page_heading'      => 0,
                            'secure'                 => 0,
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_45_TITLE'),
                        'link'         => 'index.php?option=com_users&view=profile',
                        'component_id' => ComponentHelper::getComponent('com_users')->id,
                        'params'       => [
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_46_TITLE'),
                        'link'         => 'index.php?option=com_users&view=profile&layout=edit',
                        'component_id' => ComponentHelper::getComponent('com_users')->id,
                        'params'       => [
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_47_TITLE'),
                        'link'         => 'index.php?option=com_users&view=registration',
                        'component_id' => ComponentHelper::getComponent('com_users')->id,
                        'params'       => [
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_48_TITLE'),
                        'link'         => 'index.php?option=com_users&view=remind',
                        'component_id' => ComponentHelper::getComponent('com_users')->id,
                        'params'       => [
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_49_TITLE'),
                        'link'         => 'index.php?option=com_users&view=reset',
                        'component_id' => ComponentHelper::getComponent('com_users')->id,
                        'params'       => [
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_114_TITLE'),
                        'link'         => 'index.php?option=com_users&view=login&layout=logout&task=user.menulogout',
                        'component_id' => ComponentHelper::getComponent('com_users')->id,
                        'access'       => 2,
                        'params'       => [
                            'logout' => '',
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_28_TITLE'),
                        'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[62],
                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                        'params'       => [
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                        'sampledata_module' => 'mod_users_latest',
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_29_TITLE'),
                        'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[55],
                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                        'params'       => [
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                        'sampledata_module' => 'mod_whosonline',
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_39_TITLE'),
                        'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[27],
                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                        'params'       => [
                            'menu_text'         => 1,
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                        'sampledata_module' => 'mod_login',
                    ],
                ],
            ],

            // com_wrapper
            [
                'menutype'     => $menuTypes[6],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_107_TITLE'),
                'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[71],
                'component_id' => ComponentHelper::getComponent('com_content')->id,
                'params'       => [
                    'menu_text'         => 1,
                    'show_page_heading' => 0,
                    'secure'            => 0,
                ],
                'children' => [
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_108_TITLE'),
                        'link'         => 'index.php?option=com_wrapper&view=wrapper',
                        'component_id' => ComponentHelper::getComponent('com_wrapper')->id,
                        'params'       => [
                            // External sites usually don't allow to be framed, so show an article of this site
                            'url'               => Uri::root() . 'index.php?option=com_content&view=article&tmpl=component&id=' . $articleIds[71],
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_40_TITLE'),
                        'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[56],
                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                        'params'       => [
                            'menu_text'         => 1,
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                        'sampledata_module' => 'mod_wrapper',
                    ],
                ],
            ],

            // Misc
            [
                'menutype'     => $menuTypes[6],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_31_TITLE'),
                'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[28],
                'component_id' => ComponentHelper::getComponent('com_content')->id,
                'params'       => [
                    'show_page_heading' => 0,
                    'secure'            => 0,
                ],
                'sampledata_module' => 'mod_menu',
            ],
            [
                'menutype'     => $menuTypes[6],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_32_TITLE'),
                'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[43],
                'component_id' => ComponentHelper::getComponent('com_content')->id,
                'params'       => [
                    'show_page_heading' => 0,
                    'secure'            => 0,
                ],
                'sampledata_module' => 'mod_stats',
            ],
            [
                'menutype'     => $menuTypes[6],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_33_TITLE'),
                'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[6],
                'component_id' => ComponentHelper::getComponent('com_content')->id,
                'params'       => [
                    'menu_text'         => 1,
                    'show_page_heading' => 0,
                    'secure'            => 0,
                ],
                'sampledata_module' => 'mod_banners',
            ],
            [
                'menutype'     => $menuTypes[6],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_35_TITLE'),
                'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[35],
                'component_id' => ComponentHelper::getComponent('com_content')->id,
                'params'       => [
                    'show_page_heading' => 0,
                    'secure'            => 0,
                ],
                'sampledata_module' => 'mod_random_image',
            ],
            [
                'menutype'     => $menuTypes[6],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_41_TITLE'),
                'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[18],
                'component_id' => ComponentHelper::getComponent('com_content')->id,
                'params'       => [
                    'show_page_heading' => 0,
                    'secure'            => 0,
                ],
                'sampledata_module' => 'mod_footer',
            ],
            [
                'menutype'     => $menuTypes[6],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_53_TITLE'),
                'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[58],
                'component_id' => ComponentHelper::getComponent('com_content')->id,
                'params'       => [
                    'menu_text'         => 1,
                    'show_page_heading' => 0,
                    'secure'            => 0,
                ],
                'sampledata_module' => 'mod_breadcrumbs',
            ],
            [
                'menutype'     => $menuTypes[6],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_54_TITLE'),
                'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[11],
                'component_id' => ComponentHelper::getComponent('com_content')->id,
                'params'       => [
                    'show_page_heading' => 0,
                    'secure'            => 0,
                ],
                'sampledata_module' => 'mod_custom',
            ],
            [
                'menutype'     => $menuTypes[6],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_64_TITLE'),
                'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[25],
                'component_id' => ComponentHelper::getComponent('com_content')->id,
                'params'       => [
                    'show_page_heading' => 0,
                    'secure'            => 0,
                ],
                'sampledata_module' => 'mod_languages',
            ],
            // Heading with a separator and the views for publishing states, mod_articles and the template positions
            [
                'menutype'     => $menuTypes[6],
                'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_116_TITLE'),
                'type'         => 'heading',
                'link'         => '',
                'component_id' => 0,
                'params'       => [
                    'menu_text' => 1,
                ],
                'children' => [
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_115_TITLE'),
                        'link'         => 'index.php?option=com_content&view=category&id=' . $articleCatids2[3],
                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                        'params'       => [
                            'show_headings'     => 1,
                            'list_show_date'    => 'published',
                            'show_page_heading' => 1,
                            'secure'            => 0,
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_117_TITLE'),
                        'type'         => 'separator',
                        'link'         => '',
                        'component_id' => 0,
                        'params'       => [
                            'menu_text' => 1,
                        ],
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_118_TITLE'),
                        'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[81],
                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                        'params'       => [
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                        'sampledata_module' => 'mod_articles',
                    ],
                    [
                        'menutype'     => $menuTypes[6],
                        'title'        => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_ITEM_119_TITLE'),
                        'link'         => 'index.php?option=com_content&view=article&id=' . $articleIds[82],
                        'component_id' => ComponentHelper::getComponent('com_content')->id,
                        'params'       => [
                            'show_page_heading' => 0,
                            'secure'            => 0,
                        ],
                        'sampledata_module' => 'template_positions',
                    ],
                ],
            ],
        ];

        return $this->addMenuItems($menuItems, 1);
    }

    /**
     * Tenth step to enter the sampledata. Modules
     *
     * @param AjaxEvent $event Event instance
     *
     * @return  void
     *
     * @since  3.8.0
     */
    public function onAjaxSampledataApplyStep10(AjaxEvent $event): void
    {
        if ($this->getApplication()->getInput()->get('type') !== $this->_name) {
            return;
        }

        if (!ComponentHelper::isEnabled('com_modules') || !$this->getApplication()->getIdentity()->authorise('core.edit', 'com_modules')) {
            $response            = [];
            $response['success'] = true;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_SKIPPED', 10, 'com_modules');

            $event->addResult($response);
            return;
        }

        $model  = $this->getApplication()->bootComponent('com_modules')->getMVCFactory()->createModel('Module', 'Administrator', ['ignore_request' => true]);
        $access = (int) $this->getApplication()->get('access', 1);

        // Get previously entered Data from UserStates
        $menuTypes        = $this->getApplication()->getUserState('sampledata.testing.menutypes');
        $articleCatids1   = $this->getApplication()->getUserState('sampledata.testing.articles.catids1');
        $articleCatids2   = $this->getApplication()->getUserState('sampledata.testing.articles.catids2');
        $articleCatids3   = $this->getApplication()->getUserState('sampledata.testing.articles.catids3');
        $articleCatids4   = $this->getApplication()->getUserState('sampledata.testing.articles.catids4');
        $articleCatids5   = $this->getApplication()->getUserState('sampledata.testing.articles.catids5');
        $bannerCatids     = $this->getApplication()->getUserState('sampledata.testing.banners.catids');
        $bannerClientIds  = $this->getApplication()->getUserState('sampledata.testing.banners.clientids', []);
        $accessLevel      = $this->getApplication()->getUserState('sampledata.testing.accesslevel', $access);
        $menuMapping      = $this->getApplication()->getUserState('sampledata.testing.menu_module_mapping');
        $userMenuIds      = $this->getApplication()->getUserState('sampledata.testing.menus.user');
        $parkMenuIds      = $this->getApplication()->getUserState('sampledata.testing.menus.park');
        $fruitshopMenuIds = $this->getApplication()->getUserState('sampledata.testing.menus.fruitshop');
        $frontendMenuIds  = $this->getApplication()->getUserState('sampledata.testing.menus.frontend');
        $aboutMenuIds     = $this->getApplication()->getUserState('sampledata.testing.menus.about');
        $mainMenuIds      = $this->getApplication()->getUserState('sampledata.testing.menus.main');
        $topMenuIds       = $this->getApplication()->getUserState('sampledata.testing.menus.top');

        $modules = [
            [
                'title'    => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_0_TITLE'),
                'ordering' => 1,
                'position' => 'sidebar-right',
                'module'   => 'mod_menu',
                'access'   => $access,
                'params'   => [
                    'menutype'        => $menuTypes[4],
                    'startLevel'      => 1,
                    'endLevel'        => 0,
                    'showAllChildren' => 0,
                    'moduleclass_sfx' => '_menu',
                    'cache'           => 1,
                    'cache_time'      => 900,
                    'cachemode'       => 'itemid',
                ],
            ],
            [
                'title'     => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_1_TITLE'),
                'ordering'  => 1,
                'position'  => 'bottom-a',
                'module'    => 'mod_banners',
                'access'    => $access,
                'showtitle' => 0,
                'params'    => [
                    'target'      => 1,
                    'count'       => 1,
                    'cid'         => $bannerClientIds[2] ?? 0,
                    'catid'       => [],
                    'tag_search'  => 0,
                    'ordering'    => 0,
                    'footer_text' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_1_FOOTEER_TEXT'),
                    'cache'       => 1,
                    'cache_time'  => 900,
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_2_TITLE'),
                'ordering'   => 3,
                'position'   => 'sidebar-right',
                'module'     => 'mod_menu',
                'access'     => 2,
                'assignment' => -1,
                'assigned'   => array_merge($parkMenuIds, $fruitshopMenuIds),
                'params'     => [
                    'menutype'        => $menuTypes[0],
                    'startLevel'      => 1,
                    'endLevel'        => 0,
                    'showAllChildren' => 0,
                    'moduleclass_sfx' => '_menu',
                    'cache'           => 1,
                    'cache_time'      => 900,
                    'cachemode'       => 'itemid',
                ],
            ],
            [
                'title'    => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_3_TITLE'),
                'ordering' => 1,
                'position' => 'menu',
                'module'   => 'mod_menu',
                'access'   => $access,
                'params'   => [
                    'menutype'        => $menuTypes[1],
                    'startLevel'      => 1,
                    'endLevel'        => 0,
                    'showAllChildren' => 0,
                    'class_sfx'       => ' nav-pills',
                    'cache'           => 0,
                    'cache_time'      => 900,
                    'cachemode'       => 'itemid',
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_4_TITLE'),
                'ordering'   => 2,
                'position'   => 'sidebar-left',
                'module'     => 'mod_menu',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => array_merge($parkMenuIds, [$mainMenuIds[1]]),
                'params'     => [
                    'menutype'        => $menuTypes[3],
                    'startLevel'      => 1,
                    'endLevel'        => 0,
                    'showAllChildren' => 0,
                    'cache'           => 0,
                    'cache_time'      => 900,
                    'cachemode'       => 'itemid',
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_5_TITLE'),
                'ordering'   => 4,
                'position'   => 'sidebar-right',
                'module'     => 'mod_menu',
                'access'     => $access,
                'assignment' => -1,
                'assigned'   => array_merge($parkMenuIds, $fruitshopMenuIds, [$mainMenuIds[4]]),
                'params'     => [
                    'menutype'        => $menuTypes[2],
                    'startLevel'      => 1,
                    'endLevel'        => 0,
                    'showAllChildren' => 0,
                    'moduleclass_sfx' => '_menu',
                    'cache'           => 0,
                    'cache_time'      => 900,
                    'cachemode'       => 'itemid',
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_6_TITLE'),
                'ordering'   => 1,
                'position'   => 'sitemapload',
                'module'     => 'mod_menu',
                'access'     => $access,
                'showtitle'  => 0,
                'assignment' => 0,
                'params'     => [
                    'menutype'        => $menuTypes[4],
                    'startLevel'      => 2,
                    'endLevel'        => 3,
                    'showAllChildren' => 1,
                    'class_sfx'       => 'sitemap',
                    'cache'           => 0,
                    'cache_time'      => 900,
                    'cachemode'       => 'itemid',
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_7_TITLE'),
                'ordering'   => 5,
                'position'   => 'sidebar-right',
                'module'     => 'mod_menu',
                'access'     => $access,
                'assignment' => -1,
                'assigned'   => array_merge($parkMenuIds, $fruitshopMenuIds, [$mainMenuIds[1]]),
                'params'     => [
                    'menutype'        => $menuTypes[4],
                    'startLevel'      => 1,
                    'endLevel'        => 1,
                    'showAllChildren' => 0,
                    'moduleclass_sfx' => '_menu',
                    'cache'           => 0,
                    'cache_time'      => 900,
                    'cachemode'       => 'itemid',
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_8_TITLE'),
                'ordering'   => 1,
                'module'     => 'mod_articles_archive',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['mod_articles_archive'],
                ],
                'params' => [
                    'count'      => '10',
                    'cache'      => 1,
                    'cache_time' => 900,
                    'cachemode'  => 'static',
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_9_TITLE'),
                'ordering'   => 1,
                'module'     => 'mod_articles_latest',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['mod_articles_latest'],
                ],
                'params' => [
                    'catid'      => [$articleCatids2[0]],
                    'count'      => 5,
                    'ordering'   => 'c_dsc',
                    'user_id'    => 0,
                    'cache'      => 1,
                    'cache_time' => 900,
                    'cachemode'  => 'static',
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_10_TITLE'),
                'ordering'   => 1,
                'module'     => 'mod_articles_popular',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['mod_articles_popular'],
                ],
                'params' => [
                    'catid'      => [$articleCatids2[1], $articleCatids2[2]],
                    'count'      => 5,
                    'show_front' => 1,
                    'cache'      => 1,
                    'cache_time' => 900,
                    'cachemode'  => 'static',
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_11_TITLE'),
                'ordering'   => 1,
                'module'     => 'mod_feed',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['mod_feed'],
                ],
                'params' => [
                    'rssurl'      => 'https://community.joomla.org/blogs/community.feed?type=rss',
                    'rssrtl'      => 0,
                    'rsstitle'    => 1,
                    'rssdate'     => 0,
                    'rssdesc'     => 1,
                    'rssimage'    => 1,
                    'rssitems'    => 3,
                    'rssitemdesc' => 1,
                    'rssitemdate' => 0,
                    'word_count'  => 0,
                    'cache'       => 1,
                    'cache_time'  => 900,
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_12_TITLE'),
                'ordering'   => 1,
                'module'     => 'mod_articles_news',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['mod_articles_news'],
                ],
                'params' => [
                    'catid'             => [$articleCatids2[0]],
                    'image'             => 0,
                    'item_title'        => 0,
                    'item_heading'      => 'h4',
                    'showLastSeparator' => 1,
                    'readmore'          => 1,
                    'count'             => 1,
                    'ordering'          => 'a.publish_up',
                    'cache'             => 1,
                    'cache_time'        => 900,
                    'cachemode'         => 'itemid',
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_13_TITLE'),
                'ordering'   => 1,
                'module'     => 'mod_random_image',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['mod_random_image'],
                ],
                'params' => [
                    'type'   => 'jpg',
                    'folder' => 'images/sampledata/parks/animals',
                    'width'  => 180,
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_14_TITLE'),
                'ordering'   => 1,
                'module'     => 'mod_related_items',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['mod_related_items'],
                ],
                'params' => [
                    'showDate' => 0,
                    'owncache' => 1,
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_16_TITLE'),
                'ordering'   => 1,
                'module'     => 'mod_stats',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['mod_stats'],
                ],
                'params' => [
                    'serverinfo' => 1,
                    'siteinfo'   => 1,
                    'counter'    => 1,
                    'increase'   => 0,
                    'cache'      => 1,
                    'cache_time' => 900,
                    'cachemode'  => 'static',
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_17_TITLE'),
                'ordering'   => 1,
                'position'   => 'syndicateload',
                'module'     => 'mod_syndicate',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['mod_syndicate'],
                ],
                'params' => [
                    'text'   => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_17_TEXT'),
                    'format' => 'rss',
                    'cache'  => 0,
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_18_TITLE'),
                'ordering'   => 1,
                'module'     => 'mod_users_latest',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['mod_users_latest'],
                ],
                'params' => [
                    'shownumber' => 5,
                    'cache'      => 0,
                    'cache_time' => 900,
                    'cachemode'  => 'static',
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_19_TITLE'),
                'ordering'   => 1,
                'module'     => 'mod_whosonline',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['mod_whosonline'],
                ],
                'params' => [
                    'showmode' => 2,
                    'cache'    => 0,
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_20_TITLE'),
                'ordering'   => 1,
                'module'     => 'mod_wrapper',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['mod_wrapper'],
                ],
                'params' => [
                    'url'         => 'https://www.youtube.com/embed/vb2eObvmvdI',
                    'add'         => 1,
                    'scrolling'   => 'auto',
                    'width'       => '100%',
                    'height'      => 390,
                    'height_auto' => 1,
                    'cache'       => 1,
                    'cache_time'  => 900,
                    'cachemode'   => 'static',
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_21_TITLE'),
                'ordering'   => 1,
                'module'     => 'mod_footer',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['mod_footer'],
                ],
                'params' => [
                    'cache'      => 1,
                    'cache_time' => 900,
                    'cachemode'  => 'static',
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_22_TITLE'),
                'ordering'   => 1,
                'module'     => 'mod_login',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['mod_login'],
                ],
                'params' => [
                    'greeting' => 1,
                    'name'     => 0,
                    'cache'    => 0,
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_23_TITLE'),
                'ordering'   => 1,
                'module'     => 'mod_menu',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['mod_menu'],
                ],
                'params' => [
                    'menutype'        => $menuTypes[4],
                    'startLevel'      => 1,
                    'endLevel'        => 0,
                    'showAllChildren' => 0,
                    'cache'           => 0,
                    'cache_time'      => 900,
                    'cachemode'       => 'itemid',
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_24_TITLE'),
                'ordering'   => 6,
                'position'   => 'sidebar-right',
                'module'     => 'mod_articles_latest',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => $parkMenuIds,
                'params'     => [
                    'catid'         => [$articleCatids3[1]],
                    'count'         => 5,
                    'ordering'      => 'c_dsc',
                    'user_id'       => 0,
                    'show_featured' => '',
                    'cache'         => 1,
                    'cache_time'    => 900,
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_25_TITLE'),
                'content'    => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_25_CONTENT'),
                'ordering'   => 1,
                'module'     => 'mod_custom',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['mod_custom'],
                ],
                'params' => [
                    'prepare_content' => 1,
                    'cache'           => 1,
                    'cache_time'      => 900,
                    'cachemode'       => 'static',
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_26_TITLE'),
                'ordering'   => 1,
                'module'     => 'mod_breadcrumbs',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['mod_breadcrumbs'],
                ],
                'params' => [
                    'showHere'   => 1,
                    'showHome'   => 1,
                    'homeText'   => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_26_HOMETEXT'),
                    'showLast'   => 1,
                    'cache'      => 0,
                    'cache_time' => 900,
                    'cachemode'  => 'itemid',
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_27_TITLE'),
                'ordering'   => 1,
                'module'     => 'mod_banners',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['mod_banners'],
                ],
                'params' => [
                    'target'     => 1,
                    'count'      => 1,
                    'cid'        => $bannerClientIds[0] ?? 0,
                    'catid'      => [$bannerCatids[0]],
                    'tag_search' => 0,
                    'ordering'   => 'random',
                    'cache'      => 1,
                    'cache_time' => 900,
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_28_TITLE'),
                'ordering'   => 3,
                'position'   => 'sidebar-left',
                'module'     => 'mod_menu',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => array_merge($fruitshopMenuIds, [$mainMenuIds[1]]),
                'params'     => [
                    'menutype'        => $menuTypes[5],
                    'startLevel'      => 1,
                    'endLevel'        => 0,
                    'showAllChildren' => 0,
                    'cache'           => 0,
                    'cache_time'      => 900,
                    'cachemode'       => 'itemid',
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_29_TITLE'),
                'content'    => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_29_CONTENT'),
                'ordering'   => 1,
                'position'   => 'main-top',
                'module'     => 'mod_custom',
                'access'     => $accessLevel,
                'assignment' => 1,
                'assigned'   => $fruitshopMenuIds,
                'params'     => [
                    'prepare_content' => 1,
                    'cache'           => 1,
                    'cache_time'      => 900,
                    'cachemode'       => 'static',
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_30_TITLE'),
                'ordering'   => 1,
                'module'     => 'mod_articles_categories',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['mod_articles_categories'],
                ],
                'params' => [
                    'parent'           => $articleCatids4[1],
                    'show_description' => 0,
                    'show_children'    => 0,
                    'count'            => 0,
                    'maxlevel'         => 0,
                    'item_heading'     => 4,
                    'owncache'         => 1,
                    'cache_time'       => 900,
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_31_TITLE'),
                'ordering'   => 3,
                'position'   => 'sidebar-left',
                'published'  => 0,
                'module'     => 'mod_languages',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => $parkMenuIds,
                'params'     => [
                    'image'      => 1,
                    'cache'      => 1,
                    'cache_time' => 900,
                    'cachemode'  => 'static',
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_33_TITLE'),
                'ordering'   => 1,
                'position'   => 'languageswitcherload',
                'published'  => 0,
                'module'     => 'mod_languages',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['mod_languages'],
                ],
                'params' => [
                    'image'      => 1,
                    'cache'      => 1,
                    'cache_time' => 900,
                    'cachemode'  => 'static',
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_34_TITLE'),
                'content'    => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_34_CONTENT'),
                'ordering'   => 1,
                'position'   => 'sidebar-left',
                'module'     => 'mod_custom',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => $fruitshopMenuIds,
                'params'     => [
                    'prepare_content' => 1,
                    'cache'           => 1,
                    'cache_time'      => 900,
                    'cachemode'       => 'static',
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_36_TITLE'),
                'content'    => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_36_CONTENT'),
                'ordering'   => 2,
                'position'   => 'sidebar-left',
                'module'     => 'mod_custom',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $parkMenuIds[0],
                ],
                'params' => [
                    'prepare_content' => 1,
                    'cache'           => 1,
                    'cache_time'      => 900,
                    'cachemode'       => 'static',
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_37_TITLE'),
                'ordering'   => 1,
                'module'     => 'mod_articles_category',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['mod_articles_category'],
                ],
                'params' => [
                    'mode'                         => 'normal',
                    'show_on_article_page'         => 1,
                    'show_front'                   => 'show',
                    'count'                        => 0,
                    'category_filtering_type'      => 1,
                    'catid'                        => [$articleCatids4[5]],
                    'show_child_category_articles' => 0,
                    'levels'                       => 1,
                    'author_filtering_type'        => 1,
                    'created_by'                   => [],
                    'author_alias_filtering_type'  => 1,
                    'created_by_alias'             => [],
                    'date_filtering'               => 'off',
                    'date_field'                   => 'a.created',
                    'relative_date'                => 30,
                    'article_ordering'             => 'a.title',
                    'article_ordering_direction'   => 'ASC',
                    'article_grouping'             => 'none',
                    'article_grouping_direction'   => 'ksort',
                    'month_year_format'            => 'F Y',
                    'link_titles'                  => 1,
                    'show_date'                    => 0,
                    'show_date_field'              => 'created',
                    'show_date_format'             => 'Y-m-d H:i:s',
                    'show_category'                => 0,
                    'show_hits'                    => 0,
                    'show_author'                  => 0,
                    'show_introtext'               => 0,
                    'introtext_limit'              => 100,
                    'show_readmore'                => 0,
                    'show_readmore_title'          => 1,
                    'readmore_limit'               => 15,
                    'owncache'                     => 1,
                    'cache_time'                   => 900,
                ],
            ],
            [
                'title'     => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_45_TITLE'),
                'ordering'  => 1,
                'position'  => 'bottom-a',
                'module'    => 'mod_banners',
                'access'    => $access,
                'showtitle' => 0,
                'params'    => [
                    'target'      => 1,
                    'count'       => 1,
                    'cid'         => $bannerClientIds[1] ?? 0,
                    'catid'       => [$bannerCatids[0]],
                    'tag_search'  => 0,
                    'ordering'    => 0,
                    'footer_text' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_45_FOOTER_TEXT'),
                    'cache'       => 1,
                    'cache_time'  => 900,
                ],
            ],
            [
                'title'     => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_46_TITLE'),
                'ordering'  => 1,
                'position'  => 'bottom-a',
                'module'    => 'mod_banners',
                'access'    => $access,
                'showtitle' => 0,
                'params'    => [
                    'target'      => 1,
                    'count'       => 1,
                    'cid'         => $bannerClientIds[0] ?? 0,
                    'catid'       => [$bannerCatids[0]],
                    'tag_search'  => 0,
                    'ordering'    => 0,
                    'footer_text' => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_46_FOOTER_TEXT'),
                    'cache'       => 1,
                    'cache_time'  => 900,
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_47_TITLE'),
                'ordering'   => 2,
                'module'     => 'mod_finder',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['mod_finder'],
                ],
                'params' => [
                    'show_autosuggest' => 1,
                    'show_advanced'    => 0,
                    'show_label'       => 0,
                    'show_button'      => 0,
                    'opensearch'       => 1,
                ],
            ],
            [
                'title'    => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_48_TITLE'),
                'ordering' => '2',
                'position' => 'sidebar-left',
                'module'   => 'mod_menu',
                'access'   => $access,
                'params'   => [
                    'menutype'        => $menuTypes[6],
                    'startLevel'      => 1,
                    'endLevel'        => 0,
                    'showAllChildren' => 1,
                    'cache'           => 1,
                    'cache_time'      => 900,
                    'cachemode'       => 'itemid',
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_51_TITLE'),
                'ordering'   => 1,
                'module'     => 'mod_tags_popular',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['mod_tags_popular'],
                ],
                'params' => [
                    'maximum'         => 5,
                    'timeframe'       => 'alltime',
                    'order_value'     => 'count',
                    'order_direction' => 1,
                    'display_count'   => 0,
                    'no_results_text' => 0,
                    'minsize'         => 1,
                    'maxsize'         => 2,
                    'owncache'        => 1,
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_52_TITLE'),
                'ordering'   => 1,
                'module'     => 'mod_tags_similar',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['mod_tags_similar'],
                ],
                'params' => [
                    'maximum'   => 5,
                    'matchtype' => 'any',
                    'owncache'  => 1,
                ],
            ],
            [
                'title'    => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_53_TITLE'),
                'ordering' => 1,
                'position' => 'sidebar-left',
                'module'   => 'mod_syndicate',
                'access'   => $access,
                'params'   => [
                    'display_text' => 1,
                    'text'         => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_53_TEXT'),
                    'format'       => 'rss',
                    'cache'        => 0,
                ],
            ],
            [
                'title'    => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_54_TITLE'),
                'ordering' => 1,
                'position' => 'sidebar-left',
                'module'   => 'mod_tags_similar',
                'access'   => $access,
                'params'   => [
                    'maximum'   => 5,
                    'matchtype' => 'any',
                    'owncache'  => 1,
                ],
            ],
            // Admin modules
            [
                'title'    => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_55_TITLE'),
                'content'  => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_55_CONTENT'),
                'ordering' => 5,
                'position' => 'cpanel',
                'module'   => 'mod_custom',
                'access'   => $access,
                'params'   => [
                    'prepare_content' => 1,
                    'cache'           => 1,
                    'cache_time'      => 900,
                ],
                'client_id' => 1,
            ],
            [
                'title'     => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_56_TITLE'),
                'ordering'  => 6,
                'position'  => 'cpanel',
                'published' => 0,
                'module'    => 'mod_feed',
                'access'    => $access,
                'params'    => [
                    'rssurl'      => 'https://www.joomla.org/announcements.feed?type=rss',
                    'rssrtl'      => 0,
                    'rssdesc'     => 1,
                    'rssimage'    => 1,
                    'rssitems'    => 3,
                    'rssitemdesc' => 1,
                    'cache'       => 1,
                    'cache_time'  => 900,
                ],
                'client_id' => 1,
            ],
            [
                'title'    => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_57_TITLE'),
                'ordering' => 3,
                'position' => 'cpanel',
                'module'   => 'mod_stats_admin',
                'access'   => $access,
                'params'   => [
                    'serverinfo' => 1,
                    'siteinfo'   => 1,
                    'cache'      => 1,
                    'cache_time' => 900,
                    'cachemode'  => 'static',
                ],
                'client_id' => 1,
            ],
            // Variants of the articles module, loaded in the "Articles Module" article
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_58_TITLE'),
                'ordering'   => 1,
                'module'     => 'mod_articles',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['mod_articles'],
                ],
                'params' => [
                    'catid'           => [$articleCatids3[1]],
                    'count'           => 5,
                    'show_author'     => 1,
                    'show_date'       => 1,
                    'show_introtext'  => 1,
                    'introtext_limit' => 100,
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_59_TITLE'),
                'ordering'   => 2,
                'module'     => 'mod_articles',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['mod_articles'],
                ],
                'params' => [
                    'catid'           => [$articleCatids4[5], $articleCatids4[6]],
                    'count'           => 6,
                    'articles_layout' => 1,
                    'layout_columns'  => 3,
                    'image'           => 1,
                    'img_intro_full'  => 'intro',
                    'show_introtext'  => 0,
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_60_TITLE'),
                'ordering'   => 3,
                'module'     => 'mod_articles',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['mod_articles'],
                ],
                'params' => [
                    'count'                      => 10,
                    'title_only'                 => 1,
                    'article_ordering'           => 'a.hits',
                    'article_ordering_direction' => 'DESC',
                ],
            ],
            [
                'title'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_MODULE_61_TITLE'),
                'ordering'   => 4,
                'module'     => 'mod_articles',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['mod_articles'],
                ],
                'params' => [
                    'catid'                        => [$articleCatids4[1]],
                    'show_child_category_articles' => 1,
                    'levels'                       => 1,
                    'count'                        => 20,
                    'title_only'                   => 1,
                    'article_grouping'             => 'category_title',
                ],
            ],
            // One module in each position of Cassiopeia, shown on the "Template Positions" menu item. The error positions are only used on error pages.
            [
                'title'      => Text::sprintf('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_POSITION_TITLE', 'topbar'),
                'content'    => Text::sprintf('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_POSITION_CONTENT', 'topbar'),
                'ordering'   => 1,
                'position'   => 'topbar',
                'module'     => 'mod_custom',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['template_positions'],
                ],
            ],
            [
                'title'      => Text::sprintf('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_POSITION_TITLE', 'below-top'),
                'content'    => Text::sprintf('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_POSITION_CONTENT', 'below-top'),
                'ordering'   => 1,
                'position'   => 'below-top',
                'module'     => 'mod_custom',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['template_positions'],
                ],
                'params' => [
                    'style' => 'Cassiopeia-card',
                ],
            ],
            [
                'title'      => Text::sprintf('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_POSITION_TITLE', 'search'),
                'ordering'   => 1,
                'position'   => 'search',
                'module'     => 'mod_finder',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['template_positions'],
                ],
                'params' => [
                    'show_autosuggest' => 1,
                    'show_label'       => 0,
                    'show_button'      => 1,
                ],
            ],
            [
                'title'      => Text::sprintf('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_POSITION_TITLE', 'banner'),
                'content'    => Text::sprintf('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_POSITION_CONTENT', 'banner'),
                'ordering'   => 1,
                'position'   => 'banner',
                'module'     => 'mod_custom',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['template_positions'],
                ],
                'params' => [
                    'backgroundimage' => 'images/sampledata/parks/banner_cradle.jpg',
                    'layout'          => 'cassiopeia:banner',
                ],
            ],
            [
                'title'      => Text::sprintf('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_POSITION_TITLE', 'menu'),
                'ordering'   => 1,
                'position'   => 'menu',
                'module'     => 'mod_menu',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['template_positions'],
                ],
                'params' => [
                    'menutype' => $menuTypes[3],
                    'layout'   => 'cassiopeia:dropdown-metismenu',
                ],
            ],
            [
                'title'      => Text::sprintf('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_POSITION_TITLE', 'top-a'),
                'ordering'   => 1,
                'position'   => 'top-a',
                'module'     => 'mod_menu',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['template_positions'],
                ],
                'params' => [
                    'menutype' => $menuTypes[5],
                    'layout'   => 'cassiopeia:collapse-metismenu',
                ],
            ],
            [
                'title'      => Text::sprintf('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_POSITION_TITLE', 'top-b'),
                'ordering'   => 1,
                'position'   => 'top-b',
                'module'     => 'mod_tags_popular',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['template_positions'],
                ],
                'params' => [
                    'maximum' => 10,
                    'layout'  => '_:cloud',
                ],
            ],
            [
                'title'      => Text::sprintf('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_POSITION_TITLE', 'main-bottom'),
                'ordering'   => 1,
                'position'   => 'main-bottom',
                'module'     => 'mod_articles_news',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['template_positions'],
                ],
                'params' => [
                    'catid'  => [$articleCatids3[1]],
                    'count'  => 3,
                    'layout' => '_:horizontal',
                ],
            ],
            [
                'title'      => Text::sprintf('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_POSITION_TITLE', 'breadcrumbs'),
                'ordering'   => 1,
                'position'   => 'breadcrumbs',
                'module'     => 'mod_breadcrumbs',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['template_positions'],
                ],
                'params' => [
                    'showHere' => 1,
                ],
            ],
            [
                'title'      => Text::sprintf('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_POSITION_TITLE', 'bottom-b'),
                'ordering'   => 1,
                'position'   => 'bottom-b',
                'module'     => 'mod_articles_news',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['template_positions'],
                ],
                'params' => [
                    'catid'  => [$articleCatids3[1]],
                    'count'  => 2,
                    'style'  => 'Cassiopeia-noCard',
                    'layout' => '_:vertical',
                ],
            ],
            [
                'title'      => Text::sprintf('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_POSITION_TITLE', 'footer'),
                'ordering'   => 1,
                'position'   => 'footer',
                'module'     => 'mod_footer',
                'access'     => $access,
                'assignment' => 1,
                'assigned'   => [
                    $menuMapping['template_positions'],
                ],
            ],
            [
                'title'      => Text::sprintf('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_POSITION_TITLE', 'error-403'),
                'content'    => Text::sprintf('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_POSITION_CONTENT', 'error-403'),
                'ordering'   => 1,
                'position'   => 'error-403',
                'module'     => 'mod_custom',
                'access'     => $access,
                'assignment' => 0,
            ],
            [
                'title'      => Text::sprintf('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_POSITION_TITLE', 'error-404'),
                'content'    => Text::sprintf('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MODULES_POSITION_CONTENT', 'error-404'),
                'ordering'   => 1,
                'position'   => 'error-404',
                'module'     => 'mod_custom',
                'access'     => $access,
                'assignment' => 0,
            ],
        ];

        foreach ($modules as $module) {
            // Set values which are always the same.
            $module['id']              = 0;
            $module['asset_id']        = 0;
            $module['language']        = '*';
            $module['description']     = '';

            if (!isset($module['published'])) {
                $module['published'] = 1;
            }

            $module['note'] = self::SAMPLEDATA_NOTE;

            if (!isset($module['content'])) {
                $module['content'] = '';
            }

            if (!isset($module['showtitle'])) {
                $module['showtitle'] = 1;
            }

            if (!isset($module['position'])) {
                $module['position'] = '';
            }

            if (!isset($module['params'])) {
                $module['params'] = [];
            }

            if (!isset($module['client_id'])) {
                $module['client_id'] = 0;
            }

            if (!isset($module['assignment'])) {
                $module['assignment'] = 0;
            }

            if (!$model->save($module)) {
                $this->getApplication()->getLanguage()->load('com_modules');
                $response            = [];
                $response['success'] = false;
                $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 10, $this->getApplication()->getLanguage()->_($model->getError()));

                $event->addResult($response);
                return;
            }
        }

        $response            = [];
        $response['success'] = true;
        $response['message'] = $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_STEP10_SUCCESS');

        $event->addResult($response);
    }

    /**
     * Eleventh step to enter the sampledata. Privacy, scheduler, redirects, smart search filters and messages
     *
     * @param   AjaxEvent  $event  Event instance
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    public function onAjaxSampledataApplyStep11(AjaxEvent $event): void
    {
        if ($this->getApplication()->getInput()->get('type') !== $this->_name) {
            return;
        }

        $userIds = (array) $this->getApplication()->getUserState('sampledata.testing.users', []);
        $skipped = [];

        try {
            foreach (
                [
                    'com_privacy'   => 'addPrivacyData',
                    'com_scheduler' => 'addSchedulerTasks',
                    'com_redirect'  => 'addRedirects',
                    'com_finder'    => 'addSmartSearchFilters',
                    'com_messages'  => 'addMessages',
                ] as $component => $method
            ) {
                if (!ComponentHelper::isEnabled($component) || !$this->getApplication()->getIdentity()->authorise('core.edit', $component)) {
                    $skipped[] = $component;

                    continue;
                }

                $this->$method($userIds);
            }
        } catch (\Exception $e) {
            $response            = [];
            $response['success'] = false;
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_FAILED', 11, $e->getMessage());

            $event->addResult($response);
            return;
        }

        $response            = [];
        $response['success'] = true;
        $response['message'] = $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_STEP11_SUCCESS');

        if ($skipped) {
            $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP_SKIPPED', 11, implode(', ', $skipped));
        }

        $event->addResult($response);
    }

    /**
     * Adds privacy requests in different states and privacy consents of the test users.
     *
     * @param   array  $userIds  IDs of the test users, keyed by their role.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function addPrivacyData(array $userIds): void
    {
        $db       = $this->getDatabase();
        $requests = [
            ['email' => 'test-registered@example.com', 'type' => 'export', 'status' => 0, 'date' => '-2 days'],
            ['email' => 'test-author@example.com', 'type' => 'export', 'status' => 1, 'date' => '-10 days'],
            ['email' => 'test-editor@example.com', 'type' => 'remove', 'status' => 2, 'date' => '-40 days'],
            ['email' => 'former-customer@example.com', 'type' => 'remove', 'status' => -1, 'date' => '-60 days'],
        ];

        foreach ($requests as $request) {
            $row = (object) [
                'email'                    => $request['email'],
                'requested_at'             => Factory::getDate($request['date'])->toSql(),
                'status'                   => $request['status'],
                'request_type'             => $request['type'],
                'confirm_token'            => '',
                'confirm_token_created_at' => null,
            ];

            $db->insertObject('#__privacy_requests', $row);
        }

        // Consents: valid, obsolete (0) and revoked (-1)
        foreach (['registered' => 1, 'customer' => 0, 'author' => -1] as $user => $state) {
            if (empty($userIds[$user])) {
                continue;
            }

            $row = (object) [
                'user_id' => (int) $userIds[$user],
                'state'   => $state,
                'created' => Factory::getDate('-1 month')->toSql(),
                'subject' => 'PLG_SYSTEM_PRIVACYCONSENT_SUBJECT',
                'body'    => Text::sprintf('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_PRIVACY_CONSENT_BODY', 'test-' . $user),
                'remind'  => 0,
                'token'   => '',
            ];

            $db->insertObject('#__privacy_consents', $row);
        }
    }

    /**
     * Adds disabled scheduler tasks of different types.
     *
     * @param   array  $userIds  IDs of the test users, keyed by their role.
     *
     * @return  void
     *
     * @throws  \Exception
     *
     * @since   __DEPLOY_VERSION__
     */
    private function addSchedulerTasks(array $userIds): void
    {
        $lang  = $this->getApplication()->getLanguage();
        $tasks = [
            'plg_task_requests_task_get'      => ['url' => 'https://www.joomla.org', 'timeout' => 120, 'auth' => 0, 'authType' => '', 'authKey' => ''],
            'plg_task_globalcheckin_task_get' => ['delay' => 1],
            'delete.actionlogs'               => ['logDeletePeriod' => 30],
            'checkfiles.imagesize'            => ['path' => 'images', 'dimension' => 'width', 'limit' => 1080, 'numImages' => 1],
        ];
        $i = 0;

        foreach ($tasks as $type => $taskParams) {
            /** @var \Joomla\Component\Scheduler\Administrator\Table\TaskTable $table */
            $table = $this->getApplication()->bootComponent('com_scheduler')->getMVCFactory()->createTable('Task', 'Administrator');

            $data = [
                'title'           => $lang->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_SCHEDULER_TASK_' . $i . '_TITLE'),
                'type'            => $type,
                'execution_rules' => json_encode(['rule-type' => 'interval-days', 'interval-days' => '1', 'exec-day' => '1', 'exec-time' => '03:00']),
                'cron_rules'      => json_encode(['type' => 'interval', 'exp' => 'P1D']),
                'state'           => 0,
                'next_execution'  => Factory::getDate('tomorrow 03:00')->toSql(),
                'params'          => json_encode(
                    array_merge(
                        [
                            'individual_log' => false,
                            'log_file'       => '',
                            'notifications'  => [
                                'success_mail'       => '0',
                                'failure_mail'       => '0',
                                'fatal_failure_mail' => '0',
                                'orphan_mail'        => '0',
                            ],
                        ],
                        $taskParams
                    )
                ),
                'note' => self::SAMPLEDATA_NOTE,
            ];

            if (!$table->bind($data) || !$table->check() || !$table->store()) {
                $lang->load('com_scheduler');
                throw new \Exception($lang->_($table->getError()));
            }

            $i++;
        }
    }

    /**
     * Adds redirect links: a published and an unpublished redirect and a recorded 404 error without a target.
     *
     * @param   array  $userIds  IDs of the test users, keyed by their role.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function addRedirects(array $userIds): void
    {
        $db    = $this->getDatabase();
        $root  = Uri::root();
        $now   = Factory::getDate()->toSql();
        $links = [
            ['old' => 'old-parks-page', 'new' => 'index.php?option=com_content&view=featured', 'published' => 1, 'header' => 301, 'hits' => 12],
            ['old' => 'old-fruit-shop', 'new' => 'index.php', 'published' => 0, 'header' => 301, 'hits' => 0],
            ['old' => 'missing-page', 'new' => '', 'published' => 0, 'header' => 301, 'hits' => 5],
        ];

        foreach ($links as $link) {
            $row = (object) [
                'old_url'       => $root . $link['old'],
                'new_url'       => $link['new'],
                'referer'       => '',
                'comment'       => '',
                'hits'          => $link['hits'],
                'published'     => $link['published'],
                'created_date'  => $now,
                'modified_date' => $now,
                'header'        => $link['header'],
            ];

            $db->insertObject('#__redirect_links', $row);
        }
    }

    /**
     * Adds a Smart Search filter for articles. The taxonomy only exists when content has been indexed already.
     *
     * @param   array  $userIds  IDs of the test users, keyed by their role.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function addSmartSearchFilters(array $userIds): void
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('t.id'))
            ->from($db->quoteName('#__finder_taxonomy', 't'))
            ->join('INNER', $db->quoteName('#__finder_taxonomy', 'p'), $db->quoteName('p.id') . ' = ' . $db->quoteName('t.parent_id'))
            ->where($db->quoteName('p.title') . ' = ' . $db->quote('Type'))
            ->where($db->quoteName('t.title') . ' = ' . $db->quote('Article'));

        $taxonomyIds = $db->setQuery($query)->loadColumn();
        $now         = Factory::getDate()->toSql();
        $title       = $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_FINDER_FILTER_0_TITLE');

        $row = (object) [
            'title'       => $title,
            'alias'       => ApplicationHelper::stringURLSafe($title),
            'state'       => 1,
            'created'     => $now,
            'created_by'  => $this->getApplication()->getIdentity()->id,
            'modified'    => $now,
            'modified_by' => $this->getApplication()->getIdentity()->id,
            'map_count'   => \count($taxonomyIds),
            'data'        => implode(',', $taxonomyIds),
            'params'      => '{}',
        ];

        $db->insertObject('#__finder_filters', $row);
    }

    /**
     * Adds a private message from the test manager to the current user.
     *
     * @param   array  $userIds  IDs of the test users, keyed by their role.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function addMessages(array $userIds): void
    {
        $row = (object) [
            'user_id_from' => (int) ($userIds['manager'] ?? $this->getApplication()->getIdentity()->id),
            'user_id_to'   => (int) $this->getApplication()->getIdentity()->id,
            'folder_id'    => 0,
            'date_time'    => Factory::getDate()->toSql(),
            'state'        => 0,
            'priority'     => 0,
            'subject'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MESSAGES_MESSAGE_0_SUBJECT'),
            'message'      => $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MESSAGES_MESSAGE_0_BODY'),
        ];

        $this->getDatabase()->insertObject('#__messages', $row);
    }

    /**
     * Final step to show completion of sampledata.
     *
     * @param AjaxEvent $event Event instance
     *
     * @return  void
     *
     * @since  4.0.0
     */
    public function onAjaxSampledataApplyStep12(AjaxEvent $event): void
    {
        if ($this->getApplication()->getInput()->get('type') !== $this->_name) {
            return;
        }

        // The IDs of the previous steps are not needed anymore
        $this->getApplication()->setUserState('sampledata.testing', null);

        $response            = [];
        $response['success'] = true;
        $response['message'] = Text::sprintf('PLG_SAMPLEDATA_TESTING_STEP12_SUCCESS', self::TEST_USER_PASSWORD);

        $event->addResult($response);
    }

    /**
     * Adds the Cassiopeia template styles used by the menu items of the sample data.
     *
     * @return  array  IDs of the inserted template styles, keyed by their purpose.
     *
     * @throws  \Exception
     *
     * @since   __DEPLOY_VERSION__
     */
    private function addTemplateStyles(): array
    {
        $lang     = $this->getApplication()->getLanguage();
        $factory  = $this->getApplication()->bootComponent('com_templates')->getMVCFactory();
        $defaults = [
            'brand'           => '1',
            'logoFile'        => '',
            'siteTitle'       => '',
            'siteDescription' => '',
            'useFontScheme'   => '0',
            'colorName'       => 'colors_standard',
            'fluidContainer'  => '0',
            'stickyHeader'    => '0',
            'backTop'         => '0',
        ];
        $styles   = [
            'parks' => [
                'title'  => $lang->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_TEMPLATES_STYLE_0_TITLE'),
                'params' => [
                    'siteTitle'       => $lang->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_MENU_3_TITLE'),
                    'siteDescription' => $lang->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_MENU_3_DESCRIPTION'),
                    'useFontScheme'   => 'media/templates/site/cassiopeia/css/global/fonts-local_roboto.css',
                    'colorName'       => 'colors_alternative',
                ],
            ],
            'fruitshop' => [
                'title'  => $lang->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_TEMPLATES_STYLE_1_TITLE'),
                'params' => [
                    'siteTitle'       => $lang->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_MENU_5_TITLE'),
                    'siteDescription' => $lang->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_MENUS_MENU_5_DESCRIPTION'),
                    'fluidContainer'  => '1',
                    'stickyHeader'    => '1',
                    'backTop'         => '1',
                ],
            ],
            'alternative' => [
                'title'  => $lang->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_TEMPLATES_STYLE_2_TITLE'),
                'params' => [
                    'colorName' => 'colors_alternative',
                ],
            ],
            'fluid' => [
                'title'  => $lang->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_TEMPLATES_STYLE_3_TITLE'),
                'params' => [
                    'fluidContainer' => '1',
                ],
            ],
        ];
        $ids = [];

        // Take over whether the template supports child templates from its default style, it defines where its media files are.
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName(['inheritable', 'parent']))
            ->from($db->quoteName('#__template_styles'))
            ->where($db->quoteName('template') . ' = ' . $db->quote('cassiopeia'))
            ->where($db->quoteName('client_id') . ' = 0')
            ->order($db->quoteName('home') . ' DESC');

        $template = $db->setQuery($query, 0, 1)->loadObject();

        foreach ($styles as $key => $style) {
            /** @var \Joomla\Component\Templates\Administrator\Table\StyleTable $table */
            $table = $factory->createTable('Style', 'Administrator');

            $data = [
                'template'    => 'cassiopeia',
                'client_id'   => 0,
                'home'        => '0',
                'title'       => $style['title'],
                'inheritable' => (int) ($template->inheritable ?? 1),
                'parent'      => (string) ($template->parent ?? ''),
                'params'      => json_encode(array_merge($defaults, $style['params'])),
            ];

            if (!$table->bind($data) || !$table->check() || !$table->store()) {
                $lang->load('com_templates');
                throw new \Exception($lang->_($table->getError()));
            }

            $ids[$key] = (int) $table->id;
        }

        return $ids;
    }

    /**
     * Adds a user group and an access level for restricted items of the sample data.
     *
     * @return  array  IDs of the inserted user group and access level.
     *
     * @throws  \Exception
     *
     * @since   __DEPLOY_VERSION__
     */
    private function addAccessLevel(): array
    {
        $lang    = $this->getApplication()->getLanguage();
        $factory = $this->getApplication()->bootComponent('com_users')->getMVCFactory();

        /** @var \Joomla\Component\Users\Administrator\Model\GroupModel $groupModel */
        $groupModel = $factory->createModel('Group', 'Administrator', ['ignore_request' => true]);

        $group = [
            'id'        => 0,
            'title'     => $lang->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_USERS_GROUP_0_TITLE'),
            'parent_id' => 2,
        ];

        if (!$groupModel->save($group)) {
            $lang->load('com_users');
            throw new \Exception($lang->_($groupModel->getError()));
        }

        $groupId = (int) $groupModel->getState('group.id');

        /** @var \Joomla\Component\Users\Administrator\Model\LevelModel $levelModel */
        $levelModel = $factory->createModel('Level', 'Administrator', ['ignore_request' => true]);

        $level = [
            'id'    => 0,
            'title' => $lang->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_USERS_LEVEL_0_TITLE'),
            'rules' => [$groupId],
        ];

        if (!$levelModel->save($level)) {
            $lang->load('com_users');
            throw new \Exception($lang->_($levelModel->getError()));
        }

        return [$groupId, (int) $levelModel->getState('level.id')];
    }

    /**
     * Adds a test user for each of the core user groups and the customer group. All of them get the same password.
     *
     * @param   integer  $customerGroupId  ID of the customer group.
     *
     * @return  array  IDs of the inserted users, keyed by their role.
     *
     * @throws  \Exception
     *
     * @since   __DEPLOY_VERSION__
     */
    private function addUsers(int $customerGroupId): array
    {
        $lang  = $this->getApplication()->getLanguage();
        $users = [
            'registered'    => 2,
            'author'        => 3,
            'editor'        => 4,
            'publisher'     => 5,
            'manager'       => 6,
            'administrator' => 7,
            'customer'      => $customerGroupId,
        ];
        $ids = [];

        foreach ($users as $key => $groupId) {
            $table = new \Joomla\CMS\Table\User($this->getDatabase());

            $data = [
                'name'         => $lang->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_USERS_USER_' . strtoupper($key) . '_NAME'),
                'username'     => 'test-' . $key,
                'email'        => 'test-' . $key . '@example.com',
                'password'     => UserHelper::hashPassword(self::TEST_USER_PASSWORD),
                'block'        => 0,
                'sendEmail'    => 0,
                'registerDate' => Factory::getDate()->toSql(),
                'activation'   => '',
                'params'       => '{}',
                'groups'       => [$groupId],
            ];

            // Users are stored with the table, so that no "new account" mails are sent to the example addresses
            if (!$table->bind($data) || !$table->check() || !$table->store()) {
                $lang->load('com_users');
                throw new \Exception($lang->_($table->getError()));
            }

            $ids[$key] = (int) $table->id;
        }

        return $ids;
    }

    /**
     * Adds notes for some of the test users.
     *
     * @param   array    $userIds     IDs of the test users, keyed by their role.
     * @param   integer  $categoryId  ID of the user notes category.
     *
     * @return  void
     *
     * @throws  \Exception
     *
     * @since   __DEPLOY_VERSION__
     */
    private function addUserNotes(array $userIds, int $categoryId): void
    {
        $lang  = $this->getApplication()->getLanguage();
        $notes = [
            ['user' => 'customer', 'review_time' => Factory::getDate('+1 month')->toSql()],
            ['user' => 'author', 'review_time' => null],
        ];

        foreach ($notes as $i => $note) {
            /** @var \Joomla\Component\Users\Administrator\Table\NoteTable $table */
            $table = $this->getApplication()->bootComponent('com_users')->getMVCFactory()->createTable('Note', 'Administrator');

            $data = [
                'user_id'     => $userIds[$note['user']],
                'catid'       => $categoryId,
                'subject'     => $lang->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_USERS_NOTE_' . $i . '_SUBJECT'),
                'body'        => $lang->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_USERS_NOTE_' . $i . '_BODY'),
                'state'       => 1,
                'review_time' => $note['review_time'],
            ];

            if (!$table->bind($data) || !$table->check() || !$table->store()) {
                $lang->load('com_users');
                throw new \Exception($lang->_($table->getError()));
            }
        }
    }

    /**
     * Adds the sample workflow for the recipes with its stages and transitions.
     *
     * @return  array  ID of the workflow and IDs of its stages, keyed by their name.
     *
     * @throws  \Exception
     *
     * @since   __DEPLOY_VERSION__
     */
    private function addWorkflow(): array
    {
        $lang = $this->getApplication()->getLanguage();
        $db   = $this->getDatabase();
        $user = $this->getApplication()->getIdentity();

        $this->getApplication()->bootComponent('com_workflow');

        $workflowTable = new \Joomla\Component\Workflow\Administrator\Table\WorkflowTable($db);

        $workflowTable->default         = 0;
        $workflowTable->title           = $lang->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_WORKFLOW_TITLE');
        $workflowTable->description     = $lang->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_WORKFLOW_DESCRIPTION');
        $workflowTable->published       = 1;
        $workflowTable->access          = (int) $this->getApplication()->get('access', 1);
        $workflowTable->created_user_id = $user->id;
        $workflowTable->extension       = 'com_content.article';

        if (!$workflowTable->store()) {
            throw new \Exception($lang->_($workflowTable->getError()));
        }

        $workflowId = (int) $workflowTable->id;

        // Stages, the first one is the default stage for new recipes
        $stageIds = [];

        foreach (['submitted', 'review', 'published', 'rejected'] as $i => $stage) {
            $stageTable = new \Joomla\Component\Workflow\Administrator\Table\StageTable($db);

            $stageTable->id          = 0;
            $stageTable->title       = $lang->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_WORKFLOW_STAGE_' . $i . '_TITLE');
            $stageTable->description = $lang->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_WORKFLOW_STAGE_' . $i . '_DESCRIPTION');
            $stageTable->published   = 1;
            $stageTable->ordering    = $i + 1;
            $stageTable->default     = $i === 0 ? 1 : 0;
            $stageTable->workflow_id = $workflowId;

            if (!$stageTable->store()) {
                throw new \Exception($lang->_($stageTable->getError()));
            }

            $stageIds[$stage] = (int) $stageTable->id;
        }

        // Transitions with the publishing state they set: 0 = unpublished, 1 = published
        $transitions = [
            ['from' => 'submitted', 'to' => 'review', 'publishing' => 0],
            ['from' => 'review', 'to' => 'published', 'publishing' => 1],
            ['from' => 'review', 'to' => 'rejected', 'publishing' => 0],
            ['from' => 'rejected', 'to' => 'submitted', 'publishing' => 0],
            ['from' => 'published', 'to' => 'review', 'publishing' => 0],
        ];

        foreach ($transitions as $i => $transition) {
            $transitionTable = new \Joomla\Component\Workflow\Administrator\Table\TransitionTable($db);

            $transitionTable->id            = 0;
            $transitionTable->title         = $lang->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_WORKFLOW_TRANSITION_' . $i . '_TITLE');
            $transitionTable->description   = '';
            $transitionTable->published     = 1;
            $transitionTable->ordering      = $i + 1;
            $transitionTable->workflow_id   = $workflowId;
            $transitionTable->from_stage_id = $stageIds[$transition['from']];
            $transitionTable->to_stage_id   = $stageIds[$transition['to']];
            $transitionTable->options       = json_encode(
                [
                    'publishing'             => $transition['publishing'],
                    'featuring'              => 0,
                    'notification_send_mail' => false,
                ]
            );

            if (!$transitionTable->store()) {
                throw new \Exception($lang->_($transitionTable->getError()));
            }
        }

        return [$workflowId, $stageIds];
    }

    /**
     * Reads the stages of the workflow of a category.
     *
     * @param   integer  $categoryId  ID of the category.
     *
     * @return  array  IDs of the stages, keyed by their name.
     *
     * @since   __DEPLOY_VERSION__
     */
    private function getWorkflowStages(int $categoryId): array
    {
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->select($db->quoteName('params'))
            ->from($db->quoteName('#__categories'))
            ->where($db->quoteName('id') . ' = :categoryid')
            ->bind(':categoryid', $categoryId, ParameterType::INTEGER);

        $workflowId = (int) (new Registry((string) $db->setQuery($query)->loadResult()))->get('workflow_id', 0);

        if (!$workflowId) {
            return [];
        }

        $query = $db->createQuery()
            ->select($db->quoteName('id'))
            ->from($db->quoteName('#__workflow_stages'))
            ->where($db->quoteName('workflow_id') . ' = :workflowid')
            ->order($db->quoteName('ordering'))
            ->bind(':workflowid', $workflowId, ParameterType::INTEGER);

        $ids   = $db->setQuery($query)->loadColumn();
        $names = ['submitted', 'review', 'published', 'rejected'];

        if (\count($ids) !== \count($names)) {
            return [];
        }

        return array_combine($names, array_map('intval', $ids));
    }

    /**
     * Adds a field group with a text, a list and a calendar field for the given context.
     *
     * @param   string  $key      Short name of the context, used for the language strings and field names.
     * @param   string  $context  The context of the fields, e.g. com_content.article.
     *
     * @return  array  IDs of the inserted fields, keyed by their type.
     *
     * @throws  \Exception
     *
     * @since   __DEPLOY_VERSION__
     */
    private function addFields(string $key, string $context): array
    {
        $lang       = $this->getApplication()->getLanguage();
        $access     = (int) $this->getApplication()->get('access', 1);
        $mvcFactory = $this->getApplication()->bootComponent('com_fields')->getMVCFactory();
        $prefix     = 'PLG_SAMPLEDATA_TESTING_SAMPLEDATA_FIELDS_' . strtoupper($key);

        /** @var \Joomla\Component\Fields\Administrator\Model\GroupModel $groupModel */
        $groupModel = $mvcFactory->createModel('Group', 'Administrator', ['ignore_request' => true]);

        $group = [
            'id'          => 0,
            'title'       => $lang->_($prefix . '_GROUP_TITLE'),
            'context'     => $context,
            'state'       => 1,
            'access'      => $access,
            'language'    => '*',
            'note'        => self::SAMPLEDATA_NOTE,
            'description' => '',
            'params'      => '{"display_readonly":"1"}',
        ];

        if (!$groupModel->save($group)) {
            $lang->load('com_fields');
            throw new \Exception($lang->_($groupModel->getError()));
        }

        $groupId = (int) $groupModel->getState($groupModel->getName() . '.id');

        $fields = [
            'text' => [
                'type'        => 'text',
                'fieldparams' => ['filter' => '', 'maxlength' => ''],
            ],
            'list' => [
                'type'        => 'list',
                'fieldparams' => [
                    'multiple' => 0,
                    'options'  => [
                        'options0' => ['name' => $lang->_($prefix . '_LIST_OPTION_1'), 'value' => '1'],
                        'options1' => ['name' => $lang->_($prefix . '_LIST_OPTION_2'), 'value' => '2'],
                        'options2' => ['name' => $lang->_($prefix . '_LIST_OPTION_3'), 'value' => '3'],
                    ],
                ],
            ],
            'calendar' => [
                'type'        => 'calendar',
                'fieldparams' => ['showtime' => 0],
            ],
        ];
        $ids = [];

        foreach ($fields as $type => $field) {
            /** @var \Joomla\Component\Fields\Administrator\Model\FieldModel $fieldModel */
            $fieldModel = $mvcFactory->createModel('Field', 'Administrator', ['ignore_request' => true]);
            $title      = $lang->_($prefix . '_' . strtoupper($type) . '_TITLE');

            $field['id']            = 0;
            $field['title']         = $title;
            $field['name']          = 'testing-' . $key . '-' . $type;
            $field['label']         = $title;
            $field['description']   = '';
            $field['note']          = self::SAMPLEDATA_NOTE;
            $field['default_value'] = '';
            $field['group_id']      = $groupId;
            $field['state']         = 1;
            $field['required']      = 0;
            $field['language']      = '*';
            $field['access']        = $access;
            $field['context']       = $context;
            $field['params']        = [
                'showlabel'        => '1',
                'display'          => '2',
                'display_readonly' => '2',
            ];

            if (!$fieldModel->save($field)) {
                $lang->load('com_fields');
                throw new \Exception($lang->_($fieldModel->getError()));
            }

            $ids[$type] = (int) $fieldModel->getState($fieldModel->getName() . '.id');
        }

        return $ids;
    }

    /**
     * Stores values of custom fields.
     *
     * @param   array  $fieldIds  IDs of the fields, keyed by their type.
     * @param   array  $values    The values, keyed by the item ID and then by the field type.
     *
     * @return  void
     *
     * @since   __DEPLOY_VERSION__
     */
    private function addFieldValues(array $fieldIds, array $values): void
    {
        $db = $this->getDatabase();

        foreach ($values as $itemId => $itemValues) {
            foreach ($itemValues as $type => $value) {
                if (empty($fieldIds[$type])) {
                    continue;
                }

                $row = (object) [
                    'field_id' => (int) $fieldIds[$type],
                    'item_id'  => (string) $itemId,
                    'value'    => $value,
                ];

                $db->insertObject('#__fields_values', $row);
            }
        }
    }

    /**
     * Adds categories.
     *
     * @param   array    $categories  Array holding the category arrays.
     * @param   string   $extension   Name of the extension.
     * @param   integer  $level       Level in the category tree.
     *
     * @return  array  IDs of the inserted categories.
     *
     * @throws  \Exception
     *
     * @since  3.8.0
     */
    private function addCategories(array $categories, $extension, $level)
    {
        if (empty($this->categoryModels[$extension])) {
            $model = $this->getApplication()->bootComponent('com_categories')
                ->getMVCFactory()
                ->createModel('Category', 'Administrator', ['ignore_request' => true]);

            // The model takes the type alias from the request, which is not the extension of these categories
            $model->typeAlias = $extension . '.category';

            $this->categoryModels[$extension] = $model;
        }

        $model = $this->categoryModels[$extension];

        $catIds = [];
        $access = (int) $this->getApplication()->get('access', 1);
        $user   = $this->getApplication()->getIdentity();

        foreach ($categories as $category) {
            // Set values which are always the same.
            $category['id']              = 0;
            $category['published']       = 1;
            $category['access']          = $access;
            $category['created_user_id'] = $user->id;
            $category['extension']       = $extension;
            $category['level']           = $level;
            $category['alias']           = ApplicationHelper::stringURLSafe($category['title']);
            $category['associations']    = [];
            $category['note']            = self::SAMPLEDATA_NOTE;

            // Set params to empty if not set
            if (!isset($category['params'])) {
                $category['params'] = [];
            }

            // Set description to empty if not set
            if (!isset($category['description'])) {
                $category['description'] = '';
            }

            // Language defaults to "All" (*) when not set
            if (!isset($category['language'])) {
                $category['language'] = '*';
            }

            if (!$model->save($category)) {
                $this->getApplication()->getLanguage()->load('com_categories');
                throw new \Exception($this->getApplication()->getLanguage()->_($model->getError()));
            }

            // Get ID from category we just added
            $catIds[] = $model->getState($model->getName() . '.id');
        }

        return $catIds;
    }

    /**
     * Adds articles.
     *
     * @param   array  $articles  Array holding the category arrays.
     *
     * @return  array  IDs of the inserted categories.
     *
     * @throws  \Exception
     *
     * @since  3.8.0
     */
    private function addArticles(array $articles)
    {
        $ids = [];

        $access     = (int) $this->getApplication()->get('access', 1);
        $user       = $this->getApplication()->getIdentity();
        $mvcFactory = $this->getApplication()->bootComponent('com_content')->getMVCFactory();

        foreach ($articles as $i => $article) {
            /** @var \Joomla\Component\Content\Administrator\Model\ArticleModel $model */
            $model = $mvcFactory->createModel('Article', 'Administrator', ['ignore_request' => true]);

            // Set values from language strings.
            $article['title']     = $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_ARTICLE_' . str_pad($i, 2, '0', STR_PAD_LEFT) . '_TITLE');
            $article['introtext'] = $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_ARTICLE_' . str_pad($i, 2, '0', STR_PAD_LEFT) . '_INTROTEXT');
            $article['fulltext']  = $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_ARTICLE_' . str_pad($i, 2, '0', STR_PAD_LEFT) . '_FULLTEXT');

            // Set values which are always the same.
            $article['id']           = 0;
            $article['access']       = $access;
            $article['created_by']   = $article['created_by'] ?? $user->id;
            $article['alias']        = ApplicationHelper::stringURLSafe($article['title']);
            $article['language']     = '*';
            $article['associations'] = [];
            $article['metakey']      = '';
            $article['metadesc']     = '';
            $article['note']         = self::SAMPLEDATA_NOTE;

            // Set article to published if not set.
            if (!isset($article['state'])) {
                $article['state'] = 1;
            }

            // Set article to not featured if not set.
            if (!isset($article['featured'])) {
                $article['featured'] = 0;
            }

            // Set images to empty if not set.
            if (!isset($article['images'])) {
                $article['images'] = '';
            } else {
                // JSON Encode it when set.
                $article['images'] = json_encode($article['images']);
            }

            if (!$model->save($article)) {
                $this->getApplication()->getLanguage()->load('com_content');
                throw new \Exception($this->getApplication()->getLanguage()->_($model->getError()));
            }

            // Get ID from category we just added
            $ids[] = $model->getState($model->getName() . '.id');
        }

        return $ids;
    }

    /**
     * Adds details to some of the articles: custom field values, ratings, a second version and the workflow stages.
     *
     * @param   array  $ids       IDs of the articles.
     * @param   array  $fieldIds  IDs of the article fields, keyed by their type.
     * @param   array  $stageIds  IDs of the stages of the sample workflow, keyed by their name.
     *
     * @return  void
     *
     * @throws  \Exception
     *
     * @since   __DEPLOY_VERSION__
     */
    private function addArticleDetails(array $ids, array $fieldIds, array $stageIds): void
    {
        $db = $this->getDatabase();

        if ($fieldIds) {
            $this->addFieldValues(
                $fieldIds,
                [
                    $ids[16] => ['text' => 'Cradle Mountain', 'list' => '2', 'calendar' => '2011-03-14 00:00:00'],
                    $ids[17] => ['text' => 'Ormiston Pound', 'list' => '1'],
                    $ids[79] => ['text' => 'Lemons', 'list' => '3', 'calendar' => '2024-08-01 00:00:00'],
                ]
            );
        }

        // Hits, which are reset by the table for new articles
        foreach ([16 => 120, 17 => 45, 22 => 30, 55 => 8] as $index => $hits) {
            $itemId = (int) $ids[$index];
            $query  = $db->createQuery()
                ->update($db->quoteName('#__content'))
                ->set($db->quoteName('hits') . ' = :hits')
                ->where($db->quoteName('id') . ' = :id')
                ->bind(':hits', $hits, ParameterType::INTEGER)
                ->bind(':id', $itemId, ParameterType::INTEGER);

            $db->setQuery($query)->execute();
        }

        // Ratings for the vote plugin
        foreach ([16 => [18, 4], 22 => [9, 2], 55 => [5, 1]] as $index => [$sum, $count]) {
            $rating = (object) [
                'content_id'   => (int) $ids[$index],
                'rating_sum'   => $sum,
                'rating_count' => $count,
                'lastip'       => '',
            ];

            $db->insertObject('#__content_rating', $rating);
        }

        // Save the first blog post a second time, so that it has two versions in the history
        /** @var \Joomla\Component\Content\Administrator\Model\ArticleModel $model */
        $model = $this->getApplication()->bootComponent('com_content')->getMVCFactory()
            ->createModel('Article', 'Administrator', ['ignore_request' => true]);
        $item  = $model->getItem((int) $ids[16]);

        $data = [
            'id'        => (int) $ids[16],
            'title'     => $item->title,
            'alias'     => $item->alias,
            'catid'     => (int) $item->catid,
            'introtext' => $item->introtext . $this->getApplication()->getLanguage()->_('PLG_SAMPLEDATA_TESTING_SAMPLEDATA_CONTENT_ARTICLE_16_UPDATE'),
            'fulltext'  => $item->fulltext,
            'language'  => $item->language,
        ];

        if (!$model->save($data)) {
            $this->getApplication()->getLanguage()->load('com_content');
            throw new \Exception($this->getApplication()->getLanguage()->_($model->getError()));
        }

        // Move the recipes to the stages of the sample workflow
        foreach ([79 => 'published', 80 => 'review'] as $index => $stage) {
            if (empty($stageIds[$stage])) {
                continue;
            }

            $itemId  = (int) $ids[$index];
            $stageId = (int) $stageIds[$stage];
            $query   = $db->createQuery()
                ->update($db->quoteName('#__workflow_associations'))
                ->set($db->quoteName('stage_id') . ' = :stageid')
                ->where($db->quoteName('item_id') . ' = :itemid')
                ->where($db->quoteName('extension') . ' = ' . $db->quote('com_content.article'))
                ->bind(':stageid', $stageId, ParameterType::INTEGER)
                ->bind(':itemid', $itemId, ParameterType::INTEGER);

            $db->setQuery($query)->execute();
        }
    }

    /**
     * Adds menuitems.
     *
     * @param   array    $menuItems  Array holding the menuitems arrays.
     * @param   integer  $level      Level in the category tree.
     *
     * @return  array  IDs of the inserted menuitems.
     *
     * @throws  \Exception
     *
     * @since  3.8.0
     */
    private function addMenuItems(array $menuItems, $level)
    {
        if (!$this->menuItemModel) {
            $this->menuItemModel = $this->getApplication()->bootComponent('com_menus')
                ->getMVCFactory()
                ->createModel('Item', 'Administrator', ['ignore_request' => true]);
        }

        $itemIds = [];
        $access  = (int) $this->getApplication()->get('access', 1);
        $user    = $this->getApplication()->getIdentity();

        foreach ($menuItems as $menuItem) {
            // Reset item.id in model state.
            $this->menuItemModel->setState('item.id', 0);

            // Set values which are always the same.
            $menuItem['id']              = 0;
            $menuItem['created_user_id'] = $user->id;
            $menuItem['alias']           = ApplicationHelper::stringURLSafe($menuItem['title']);
            $menuItem['published']       = 1;
            $menuItem['language']        = '*';
            $menuItem['note']            = self::SAMPLEDATA_NOTE;
            $menuItem['img']             = '';
            $menuItem['browserNav']      = 0;
            $menuItem['associations']    = [];
            $menuItem['client_id']       = 0;
            $menuItem['level']           = $level;

            // Set access to default if not set
            if (!isset($menuItem['access'])) {
                $menuItem['access'] = $access;
            }

            // Set type to 'component' if not set
            if (!isset($menuItem['type'])) {
                $menuItem['type'] = 'component';
            }

            // Set template_style_id to global if not set
            if (!isset($menuItem['template_style_id'])) {
                $menuItem['template_style_id'] = 0;
            }

            // Set home if not set
            if (!isset($menuItem['home'])) {
                $menuItem['home'] = 0;
            }

            // Set parent_id to root (1) if not set
            if (!isset($menuItem['parent_id'])) {
                $menuItem['parent_id'] = 1;
            }

            if (!$this->menuItemModel->save($menuItem)) {
                // Try two times with another alias (-1 and -2).
                $menuItem['alias'] .= '-1';

                if (!$this->menuItemModel->save($menuItem)) {
                    $menuItem['alias'] = substr_replace($menuItem['alias'], '2', -1);

                    if (!$this->menuItemModel->save($menuItem)) {
                        throw new \Exception($menuItem['title'] . ' => ' . $menuItem['alias'] . ' : ' . $this->menuItemModel->getError());
                    }
                }
            }

            // Get ID from menuitem we just added
            $id        = $this->menuItemModel->getstate('item.id');
            $itemIds[] = $id;

            if (isset($menuItem['sampledata_module'])) {
                $this->menuModuleMapping[$menuItem['sampledata_module']] = $id;
            }

            if (isset($menuItem['children'])) {
                foreach ($menuItem['children'] as &$item) {
                    $item['parent_id'] = $id;
                }

                $itemIds = array_merge($itemIds, $this->addMenuItems($menuItem['children'], $level + 1));
            }
        }

        return $itemIds;
    }
}
